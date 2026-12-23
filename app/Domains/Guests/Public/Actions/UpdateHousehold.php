<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Actions\GrantPermission;
use App\Domains\Access\Public\Actions\RevokeAccessLinksForPeople;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Exceptions\GroupRefused;
use App\Domains\Access\Public\Queries\ListAccountLinkedPeople;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\GroupsOnCreate;
use App\Domains\Guests\Internal\PlusOneOnCreate;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Exceptions\GuestsEditRefused;
use App\Domains\Guests\Public\Exceptions\HouseholdChanged;
use App\Domains\Guests\Public\Exceptions\HouseholdUpdateRefused;
use App\Domains\Guests\Public\Exceptions\PlusOneRefused;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : remplace le nom, le contact et les membres d'un foyer du mariage du contexte. Un membre sans identifiant est
 * créé ; un membre existant qui n'est plus dans la demande est supprimé (suppression douce). Un identifiant de foyer ou
 * de membre inconnu, d'un autre mariage ou d'un autre foyer lève `ModelNotFoundException` (404) : aucun oracle d'existence (S5).
 * Le plafond de personnes du mariage s'applique au solde (créés moins supprimés, m58), contrôlé sous le verrou du mariage (m60).
 *
 * Seuls les membres que le formulaire affichait (`seenIds`) peuvent être retirés (m160) : une personne rattachée entre-temps
 * (fiche d'une personne, « Rattacher à un foyer existant ») n'est jamais supprimée sans trace. Si le foyer a changé depuis,
 * l'Action lève `HouseholdChanged` sans rien écrire ; le contrôle se fait sous le même verrou que l'écriture.
 *
 * Une personne liée à un compte du mariage n'est jamais retirée du foyer (m72, S9) : le résolveur ignore les personnes
 * supprimées, donc les grants de ses groupes cesseraient de s'appliquer sans `team.manage` ni refus journalisé (même
 * garde que `DeleteHousehold`). Le refus (`HouseholdUpdateRefused`, règle seulement) est journalisé après l'annulation
 * de la transaction (m45).
 *
 * Les groupes demandés pour un **nouveau** membre (`groupIds`, 24f) sont posés dans la même transaction par `AddPeopleToGroup` :
 * un groupe refusé ou inconnu annule toute la modification, de même qu'un nouveau groupe (`newGroups`) dont le nom est pris. Ceux d'un membre existant sont ignorés (ses groupes se gèrent à part). Le +1 d'un nouveau membre (`plusOneAllowed`, 32c1) s'accorde dans la même transaction (`GuestsEditRefused` sans `guests.edit`) ; celui d'un membre existant se règle dans la même transaction si `plusOneAllowed` n'est pas nul (32c2). Retirer du foyer une personne dont le +1 reste est refusé (`PlusOneRefused`, m169) : le +1 ne devient jamais orphelin ; le retirer avec elle est permis.
 *
 * @throws ModelNotFoundException
 * @throws GrantRefused
 * @throws GuestsEditRefused
 * @throws GroupRefused
 * @throws GuestLimitReached
 * @throws HouseholdUpdateRefused
 * @throws HouseholdChanged
 * @throws PlusOneRefused
 */
final readonly class UpdateHousehold
{
    public function __construct(
        private SerializedPerWedding $serialized,
        private CountRemainingGuestSlots $remaining,
        private ListAccountLinkedPeople $linked,
        private RecordAuditEvent $audit,
        private GroupsOnCreate $groups,
        private PlusOneOnCreate $plusOne,
        private SetPlusOneAllowance $setPlusOne,
        private RevokeAccessLinksForPeople $revokeAccessLinks,
    ) {}

    public function __invoke(User $actor, string $householdId, HouseholdInput $input): void
    {
        try {
            ($this->serialized)(CountRemainingGuestSlots::LOCK, fn () => ($this->serialized)(GrantPermission::LOCK, fn () => $this->update($actor, $householdId, $input)));
        } catch (GrantRefused $refused) {
            $this->groups->refused($actor, $refused);

            throw $refused;
        } catch (HouseholdUpdateRefused $refused) {
            ($this->audit)(AuditAction::HouseholdUpdateRefused, $actor, meta: ['rule' => 'linked_account']);

            throw $refused;
        }
    }

    private function update(User $actor, string $householdId, HouseholdInput $input): void
    {
        $household = Household::query()->findOrFail($householdId);
        $current = $household->people()->get()->keyBy('id');
        $keptIds = [];

        foreach ($input->members as $member) {
            if ($member->id === null) {
                continue;
            }

            if (! $current->has($member->id)) {
                if (in_array($member->id, $input->seenIds ?? [], true)) {
                    throw HouseholdChanged::sinceOpened();
                }

                throw (new ModelNotFoundException)->setModel(Person::class, [$member->id]);
            }

            $keptIds[] = $member->id;
        }

        $created = count($input->members) - count($keptIds);
        $removed = $current->count() - count($keptIds);

        if ($created - $removed > ($this->remaining)()) {
            throw GuestLimitReached::for(CountRemainingGuestSlots::maxPeople());
        }

        $dropped = array_values(array_diff($current->keys()->all(), $keptIds));

        if (array_diff($dropped, $input->seenIds ?? []) !== []) {
            throw HouseholdChanged::sinceOpened();
        }

        if ($dropped !== [] && ($this->linked)($dropped) !== []) {
            throw HouseholdUpdateRefused::linkedAccount();
        }

        if ($dropped !== [] && Person::query()->whereIn('plus_one_of', $dropped)->whereNotIn('id', $dropped)->exists()) {
            throw PlusOneRefused::bringsPlusOne();
        }

        $household->fill(['name' => $input->name, 'email' => $input->email, 'phone' => $input->phone, 'address' => $input->address]);
        $household->save();

        foreach ($current as $id => $person) {
            if (! in_array($id, $keptIds, true)) {
                $person->delete();
            }
        }

        // m191 : un lien d'accès en attente qui visait une personne retirée ne doit pas survivre à sa suppression.
        ($this->revokeAccessLinks)($dropped);

        $groupIds = [];
        $newGroups = [];
        $plusOnes = [];
        $existingPlusOnes = [];

        foreach ($input->members as $member) {
            $person = $member->id === null ? new Person : $current->get($member->id);

            if (! $person instanceof Person) {
                continue;
            }

            $person->fill([
                'first_name' => $member->firstName,
                'last_name' => $member->lastName,
                'kind' => $member->kind,
                'email' => $member->email,
                'phone' => $member->phone,
            ]);
            $person->household_id = $household->id;
            $person->save();

            if ($member->id === null && $member->groupIds !== []) {
                $groupIds[$person->id] = $member->groupIds;
            }

            if ($member->id === null && $member->plusOneAllowed === true) {
                $plusOnes[] = $person->id;
            }

            if ($member->id !== null && $member->plusOneAllowed !== null) {
                $existingPlusOnes[$person->id] = $member->plusOneAllowed;
            }

            if ($member->id === null && $member->newGroups !== []) {
                $newGroups[$person->id] = $member->newGroups;
            }
        }

        if ($groupIds !== [] || $newGroups !== []) {
            ($this->groups)($actor, $groupIds, $newGroups);
        }

        ($this->plusOne)($actor, $plusOnes);

        foreach ($existingPlusOnes as $personId => $allowed) {
            ($this->setPlusOne)($actor, $personId, $allowed);
        }
    }
}
