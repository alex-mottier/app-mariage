<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Access\Public\Actions\MoveInvitationLink;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Exceptions\HouseholdFull;
use App\Domains\Guests\Public\Exceptions\HouseholdMergeRefused;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Fusion de foyers du mariage du contexte (57b), sous le verrou des invités posé par l'appelant. Le foyer gardé est le plus
 * ancien : il reprend les personnes (supprimées en douceur comprises), leurs réponses (`attendances`), le
 * journal d'accès et le lien d'invitation actif des autres, qui sont ensuite supprimés en douceur. Le journal des envois de réponse (`rsvp_submissions`) est en ajout seul : il reste
 * attaché au foyer fusionné, que l'on retrouve supprimé en douceur. Un contact manquant du foyer
 * gardé est repris du foyer fusionné. Les foyers doivent partager la même adresse normalisée non vide : sinon la proposition
 * est périmée (`HouseholdMergeRefused`). Jamais d'adresse ni de nom dans le journal (S12).
 */
final readonly class HouseholdMerger
{
    public function __construct(private RecordAuditEvent $audit, private MoveInvitationLink $moveLink) {}

    /**
     * @param  list<string>  $householdIds
     * @return string l'identifiant du foyer gardé
     *
     * @throws ModelNotFoundException
     * @throws HouseholdMergeRefused
     * @throws HouseholdFull
     */
    public function __invoke(User $actor, array $householdIds): string
    {
        $ids = array_values(array_unique(array_map(strtolower(...), $householdIds)));

        if (count($ids) < 2) {
            throw HouseholdMergeRefused::stale();
        }

        $households = Household::query()->whereIn('id', $ids)->orderBy('id')->get();

        if ($households->count() !== count($ids)) {
            throw (new ModelNotFoundException)->setModel(Household::class, $ids);
        }

        $key = AddressKey::of($households->first()?->address);

        if ($key === null || $households->contains(fn (Household $household): bool => AddressKey::of($household->address) !== $key)) {
            throw HouseholdMergeRefused::stale();
        }

        $kept = $households->firstOrFail();
        $max = config()->integer('guests.max_household_members', 20);

        if (Person::query()->whereIn('household_id', $ids)->count() > $max) {
            throw HouseholdFull::for($max);
        }

        foreach ($households->slice(1) as $merged) {
            $this->absorb($actor, $kept, $merged);
        }

        $kept->save();
        $members = Person::query()->where('household_id', $kept->id)->count();

        ($this->audit)(AuditAction::HouseholdsMerged, $actor, $kept, ['members' => $members]);

        return $kept->id;
    }

    private function absorb(User $actor, Household $kept, Household $merged): void
    {
        // Un seul UPDATE : la clé étrangère composite du +1 est contrôlée en fin d'instruction, le +1 suit donc son invité.
        Person::withTrashed()->where('household_id', $merged->id)->update(['household_id' => $kept->id]);
        Attendance::query()->where('answered_by_household_id', $merged->id)->update(['answered_by_household_id' => $kept->id]);
        AccessLog::query()->where('household_id', $merged->id)->update(['household_id' => $kept->id]);

        ($this->moveLink)($actor, $merged->id, $kept->id);

        $kept->email ??= $merged->email;
        $kept->phone ??= $merged->phone;
        $merged->delete();
    }
}
