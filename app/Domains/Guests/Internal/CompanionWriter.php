<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Access\Public\Actions\RevokeAccessLinksForPeople;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Public\Data\CompanionChange;
use App\Domains\Guests\Public\Data\CompanionInput;
use App\Domains\Guests\Public\Data\RsvpRefusal;
use App\Domains\Guests\Public\Exceptions\RsvpRefused;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Domains\Guests\Public\Queries\InvitedEvents;
use Illuminate\Support\Str;

/**
 * Écrit l'accompagnant (+1) d'une personne du foyer de la session (32d, S3, S5, S4, m170, m171). Appelé seulement par `SubmitRsvp`,
 * **sous les verrous du mariage** pris dans l'ordre `guests`, `plus-one`, `rsvp`, et dans la même transaction que les réponses :
 * un refus (`RsvpRefused`) annule tout l'envoi. Le foyer vient de la session ; la personne qui amène le +1 est cherchée dans ce
 * foyer : elle existe, a l'accord (relu), n'est pas elle-même un +1 et, pour ajouter ou renommer, est invitée à au moins un événement
 * ouvert aux réponses. Pour un nouveau +1, il reste de la place dans le foyer et dans le mariage (`Full`). Un +1 existant est mis à
 * jour, jamais doublé. `null` retire le +1 : ses réponses sont effacées, son lien remis à nul (m170) puis il est supprimé en douceur.
 * Le +1 est un invité adulte du même foyer, sans groupe : ses événements sont ceux de la personne qui l'amène (`InvitedEvents`).
 * Le nom est du texte brut (S4) : espaces réduits, ni caractère de contrôle ni `<` `>`, prénom de 1 à 100 caractères, nom de 100 au plus.
 * Le journal des accès est écrit par l'appelant, sans nom ; le journal des envois reçoit l'ajout, le changement de nom et le retrait, avec l'identifiant du +1 seulement (m174).
 *
 * @throws RsvpRefused
 */
final readonly class CompanionWriter
{
    public function __construct(private CountRemainingGuestSlots $remaining, private InvitedEvents $invited, private RevokeAccessLinksForPeople $revokeAccessLinks) {}

    /**
     * @return array{companion: 'added'|'renamed'|'removed', person_id: string}|null ce qui a changé (m174, sans nom), ou `null` (inchangé)
     *
     * @throws RsvpRefused
     */
    public function __invoke(string $householdId, CompanionChange $change): ?array
    {
        try {
            return $this->apply($householdId, $change);
        } catch (RsvpRefused $refused) {
            throw new RsvpRefused($refused->reason, strtolower($change->personId));
        }
    }

    /**
     * @return array{companion: 'added'|'renamed'|'removed', person_id: string}|null
     *
     * @throws RsvpRefused
     */
    private function apply(string $householdId, CompanionChange $change): ?array
    {
        $name = $change->companion === null ? null : self::cleaned($change->companion);

        if (! Str::isUuid($householdId) || ! Str::isUuid($change->personId)) {
            throw new RsvpRefused(RsvpRefusal::Refused);
        }

        $household = Household::query()->find(strtolower($householdId));
        $bringer = $household instanceof Household ? Person::query()->where('household_id', $household->id)->find(strtolower($change->personId)) : null;

        if (! $household instanceof Household || ! $bringer instanceof Person || ! $bringer->plus_one_allowed || $bringer->plus_one_of !== null) {
            throw new RsvpRefused(RsvpRefusal::Refused);
        }

        $plusOne = Person::query()->where('plus_one_of', $bringer->id)->first();

        if ($name === null) {
            if (! $plusOne instanceof Person) {
                return null;
            }

            $this->remove($plusOne);

            return ['companion' => 'removed', 'person_id' => $plusOne->id];
        }

        $this->assertInvitedSomewhere($household->id, $bringer->id);

        if ($plusOne instanceof Person) {
            if ($plusOne->first_name !== $name['first'] || $plusOne->last_name !== $name['last']) {
                $plusOne->first_name = $name['first'];
                $plusOne->last_name = $name['last'];
                $plusOne->save();

                return ['companion' => 'renamed', 'person_id' => $plusOne->id];
            }

            return null;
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

        return ['companion' => 'added', 'person_id' => $created->id];
    }

    /** Une personne invitée à aucun événement ouvert aux réponses n'a pas de formulaire : on ne lui crée pas de +1. */
    private function assertInvitedSomewhere(string $householdId, string $bringerId): void
    {
        $invited = ($this->invited)($householdId);
        $open = [];

        foreach ($invited->events ?? [] as $event) {
            if ($event->rsvpEnabled) {
                $open[$event->id] = true;
            }
        }

        foreach ($invited->eventIdsByPerson[$bringerId] ?? [] as $eventId) {
            if (isset($open[$eventId])) {
                return;
            }
        }

        throw new RsvpRefused(RsvpRefusal::Refused);
    }

    private function remove(Person $plusOne): void
    {
        Attendance::query()->where('person_id', $plusOne->id)->delete();

        $plusOne->plus_one_of = null;
        $plusOne->save();
        $plusOne->delete();
        ($this->revokeAccessLinks)([$plusOne->id]);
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

        if ($first === '' || mb_strlen($first) > CompanionInput::MAX_NAME || mb_strlen($last) > CompanionInput::MAX_NAME) {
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
