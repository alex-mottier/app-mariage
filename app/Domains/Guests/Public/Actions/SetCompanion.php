<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Internal\Attendance;
use App\Domains\Guests\Internal\RsvpDeadline;
use App\Domains\Guests\Public\Data\AccessKind;
use App\Domains\Guests\Public\Data\CompanionInput;
use App\Domains\Guests\Public\Data\RsvpRefusal;
use App\Domains\Guests\Public\Exceptions\RsvpRefused;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Support\Str;

/**
 * Action : l'invité saisit, change ou retire l'accompagnant (+1) d'une personne de son foyer (32d, S3, S5, m170, m171). Le foyer vient
 * de **la session invité** et la personne qui amène le +1 est cherchée dans ce foyer : aucun identifiant de foyer ni de lien n'est lu
 * d'une demande. Tous les contrôles se font sous les verrous du mariage, pris dans l'ordre `guests` puis `plus-one` puis `rsvp` (celui
 * de `SubmitRsvp`, pour qu'une réponse n'arrive pas pour un +1 qu'on retire) : la personne existe dans le foyer, elle a l'accord
 * (relu), elle n'est pas elle-même un +1, la date limite n'est pas passée, et, pour un nouveau +1, il reste de la place dans le
 * foyer et dans le mariage (`Full`). Un +1 existant est mis à jour, jamais doublé. `null` retire le +1 : ses réponses sont effacées,
 * son lien remis à nul (m170 : l'index unique ne compte plus la ligne) puis il est supprimé en douceur. Le +1 est un invité adulte du
 * même foyer, sans groupe : ses événements sont calculés depuis ceux de la personne qui l'amène (`InvitedEvents`). Le nom est du texte brut
 * (S4) : espaces réduits, pas de caractère de contrôle ni de `<` `>`, prénom de 1 à 100 caractères, nom de 100 au plus. Chaque
 * changement est noté au journal des accès (`Answered`) sans aucun nom. Un refus n'écrit rien.
 *
 * @throws RsvpRefused
 */
final readonly class SetCompanion
{
    public const int MAX_NAME = 100;

    public function __construct(private SerializedPerWedding $serialized, private RsvpDeadline $deadline, private RecordAccess $access, private CountRemainingGuestSlots $remaining) {}

    public function __invoke(string $householdId, string $bringerId, ?CompanionInput $companion): void
    {
        $name = $companion === null ? null : self::cleaned($companion);

        if (! $this->deadline->isOpen()) {
            throw new RsvpRefused(RsvpRefusal::Closed);
        }

        if (! Str::isUuid($householdId) || ! Str::isUuid($bringerId)) {
            throw new RsvpRefused(RsvpRefusal::Refused);
        }

        ($this->serialized)(CountRemainingGuestSlots::LOCK, fn () => ($this->serialized)(SetPlusOneAllowance::LOCK, fn () => ($this->serialized)('rsvp', function () use ($householdId, $bringerId, $name): void {
            if (! $this->deadline->isOpen()) {
                throw new RsvpRefused(RsvpRefusal::Closed);
            }

            $household = Household::query()->find(strtolower($householdId));
            $bringer = $household instanceof Household ? Person::query()->where('household_id', $household->id)->find(strtolower($bringerId)) : null;

            if (! $household instanceof Household || ! $bringer instanceof Person || ! $bringer->plus_one_allowed || $bringer->plus_one_of !== null) {
                throw new RsvpRefused(RsvpRefusal::Refused);
            }

            $plusOne = Person::query()->where('plus_one_of', $bringer->id)->first();

            if ($name === null) {
                if ($plusOne instanceof Person) {
                    $this->remove($plusOne);
                    ($this->access)($household->id, AccessKind::Answered);
                }

                return;
            }

            if ($plusOne instanceof Person) {
                if ($plusOne->first_name !== $name['first'] || $plusOne->last_name !== $name['last']) {
                    $plusOne->first_name = $name['first'];
                    $plusOne->last_name = $name['last'];
                    $plusOne->save();
                    ($this->access)($household->id, AccessKind::Answered);
                }

                return;
            }

            $max = config()->integer('guests.max_household_members', 20);

            if ($household->people()->count() >= $max || ($this->remaining)() < 1) {
                throw new RsvpRefused(RsvpRefusal::Full);
            }

            $created = new Person;
            $created->fill(['first_name' => $name['first'], 'last_name' => $name['last'], 'kind' => PersonKind::Adult]);
            $created->household_id = $household->id;
            $created->plus_one_of = $bringer->id;
            $created->save();

            ($this->access)($household->id, AccessKind::Answered);
        })));
    }

    private function remove(Person $plusOne): void
    {
        Attendance::query()->where('person_id', $plusOne->id)->delete();

        $plusOne->plus_one_of = null;
        $plusOne->save();
        $plusOne->delete();
    }

    /**
     * @return array{first: string, last: string|null}
     *
     * @throws RsvpRefused
     */
    private static function cleaned(CompanionInput $input): array
    {
        $first = self::text($input->firstName);
        $last = $input->lastName === null ? '' : self::text($input->lastName);

        if ($first === '' || mb_strlen($first) > self::MAX_NAME || mb_strlen($last) > self::MAX_NAME) {
            throw new RsvpRefused(RsvpRefusal::InvalidName);
        }

        return ['first' => $first, 'last' => $last === '' ? null : $last];
    }

    private static function text(string $value): string
    {
        if (! mb_check_encoding($value, 'UTF-8') || preg_match('/[\p{C}<>]/u', str_replace(["\t", "\n", "\r"], ' ', $value)) === 1) {
            throw new RsvpRefused(RsvpRefusal::InvalidName);
        }

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
