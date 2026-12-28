<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Actions\RevokeInvitationLink;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Exceptions\GuestsEditRefused;
use App\Domains\Guests\Public\Exceptions\HouseholdFull;
use App\Domains\Guests\Public\Exceptions\PlusOneRefused;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : déplace une personne d'un foyer à un autre du mariage du contexte (57b), pour corriger une proposition. `guests.edit`
 * vérifié ici. La personne et le foyer d'arrivée sont cherchés dans le mariage (inconnu, supprimé ou d'un autre mariage :
 * `ModelNotFoundException`, 404, S5). Le foyer d'arrivée respecte la taille maximale (`HouseholdFull`). Un +1 reste avec la
 * personne qui l'amène, et celle-ci ne le quitte pas (`PlusOneRefused`) : le +1 ne devient jamais orphelin. Un foyer laissé sans
 * personne est supprimé en douceur et son lien d'invitation révoqué. Déplacer vers son propre foyer ne change rien.
 *
 * @throws GuestsEditRefused
 * @throws ModelNotFoundException
 * @throws HouseholdFull
 * @throws PlusOneRefused
 */
final readonly class MovePersonToHousehold
{
    public function __construct(private SerializedPerWedding $serialized, private ResolvePermissions $permissions, private RecordAuditEvent $audit, private RevokeInvitationLink $revokeLink) {}

    public function __invoke(User $actor, string $personId, string $householdId): void
    {
        if (! ($this->permissions)($actor)->has(Permission::GuestsEdit)) {
            throw GuestsEditRefused::notAllowed();
        }

        ($this->serialized)(CountRemainingGuestSlots::LOCK, function () use ($actor, $personId, $householdId): void {
            $person = Person::query()->findOrFail($personId);
            $target = Household::query()->findOrFail($householdId);

            if ($person->household_id === $target->id) {
                return;
            }

            if ($person->plus_one_of !== null) {
                throw PlusOneRefused::staysWithGuest();
            }

            if (Person::query()->where('plus_one_of', $person->id)->exists()) {
                throw PlusOneRefused::bringsPlusOne();
            }

            $max = config()->integer('guests.max_household_members', 20);

            if ($target->people()->count() >= $max) {
                throw HouseholdFull::for($max);
            }

            $sourceId = $person->household_id;
            $person->household_id = $target->id;
            $person->save();

            if (! Person::query()->where('household_id', $sourceId)->exists()) {
                ($this->revokeLink)($actor, $sourceId);
                Household::query()->findOrFail($sourceId)->delete();
            }

            ($this->audit)(AuditAction::PersonMoved, $actor, $target);
        });
    }
}
