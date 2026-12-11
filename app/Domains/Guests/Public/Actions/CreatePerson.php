<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Exceptions\GroupRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\GroupsOnCreate;
use App\Domains\Guests\Internal\HouseholdName;
use App\Domains\Guests\Internal\PlusOneOnCreate;
use App\Domains\Guests\Public\Data\PersonInput;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Exceptions\GuestsEditRefused;
use App\Domains\Guests\Public\Exceptions\HouseholdFull;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : ajoute une personne seule au mariage du contexte, `guests.edit` vérifié ici (défense en profondeur, en plus de la
 * route). Sans foyer demandé, un foyer d'une personne est créé avec elle, nommé d'après elle ; avec un identifiant de foyer,
 * la personne y est rattachée. Un foyer inconnu, supprimé ou d'un autre mariage lève `ModelNotFoundException` (404, aucun
 * oracle d'existence, S5) ; `wedding_id` vient du contexte, jamais de la demande. Le plafond de personnes du mariage (m58)
 * et celui du foyer sont contrôlés sous le verrou du mariage (m60), sans rien écrire en cas de refus. Renvoie l'identifiant
 * de la personne. Les groupes demandés (`groupIds`) sont posés dans la même transaction par `AddPeopleToGroup` (24f) : un groupe
 * refusé (`GrantRefused`, S9) ou inconnu (`ModelNotFoundException`) annule aussi la personne et son foyer neuf. Les nouveaux groupes
 * (`newGroups`) sont créés dans cette transaction par `CreateGroup` : un nom déjà pris ou le plafond atteint (`GroupRefused`) annule tout. `plusOneAllowed` accorde un +1 dans la même transaction par `SetPlusOneAllowance` (32c1). Le refus de `guests.edit` est un `GuestsEditRefused`, distinct du refus d'un groupe (`GrantRefused`, m166).
 *
 * @throws GuestsEditRefused
 * @throws GrantRefused
 * @throws GroupRefused
 * @throws ModelNotFoundException
 * @throws GuestLimitReached
 * @throws HouseholdFull
 */
final readonly class CreatePerson
{
    public function __construct(private SerializedPerWedding $serialized, private CountRemainingGuestSlots $remaining, private ResolvePermissions $permissions, private GroupsOnCreate $groups, private PlusOneOnCreate $plusOne) {}

    public function __invoke(User $actor, PersonInput $input): string
    {
        if (! ($this->permissions)($actor)->has(Permission::GuestsEdit)) {
            throw GuestsEditRefused::notAllowed();
        }

        try {
            return $this->create($actor, $input);
        } catch (GrantRefused $refused) {
            $this->groups->refused($actor, $refused);

            throw $refused;
        }
    }

    private function create(User $actor, PersonInput $input): string
    {
        return ($this->serialized)(CountRemainingGuestSlots::LOCK, function () use ($actor, $input): string {
            $household = $input->householdId === null ? null : Household::query()->findOrFail($input->householdId);

            if ($household instanceof Household && $household->people()->count() >= config()->integer('guests.max_household_members', 20)) {
                throw HouseholdFull::for(config()->integer('guests.max_household_members', 20));
            }

            if (($this->remaining)() < 1) {
                throw GuestLimitReached::for(CountRemainingGuestSlots::maxPeople());
            }

            if (! $household instanceof Household) {
                $household = new Household;
                $household->fill(['name' => HouseholdName::forPerson($input->firstName, $input->lastName)]);
                $household->save();
            }

            $person = new Person;
            $person->fill([
                'first_name' => $input->firstName,
                'last_name' => $input->lastName,
                'kind' => $input->kind,
                'email' => $input->email,
                'phone' => $input->phone,
            ]);
            $person->household_id = $household->id;
            $person->save();

            if ($input->groupIds !== [] || $input->newGroups !== []) {
                ($this->groups)($actor, [$person->id => $input->groupIds], [$person->id => $input->newGroups]);
            }

            if ($input->plusOneAllowed) {
                ($this->plusOne)($actor, [$person->id]);
            }

            return $person->id;
        });
    }
}
