<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Exceptions\GroupRefused;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Exceptions\GuestsEditRefused;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use InvalidArgumentException;

/**
 * Écriture d'un foyer neuf et de ses membres, **sans contrôle de droit** (m167) : le chemin interne de l'import (job sans
 * compte connecté, lignes déjà validées) et le corps de l'Action publique `CreateHousehold`, qui revérifie `guests.edit`
 * avant de l'appeler. Ne jamais l'appeler depuis une route ou une API.
 *
 * Refuse, sans rien écrire, si le plafond de personnes du mariage serait dépassé (m58), sous le verrou du mariage (m60).
 * Les groupes demandés (24f) et le +1 accordé (32c1) sont posés dans la même transaction au nom de `$actor`, obligatoire dès
 * que l'un d'eux est demandé : un refus annule le foyer entier.
 *
 * @throws GuestLimitReached
 * @throws GrantRefused
 * @throws GroupRefused
 * @throws GuestsEditRefused
 * @throws InvalidArgumentException
 */
final readonly class HouseholdCreation
{
    public function __construct(private SerializedPerWedding $serialized, private CountRemainingGuestSlots $remaining, private GroupsOnCreate $groups, private PlusOneOnCreate $plusOne) {}

    public function __invoke(HouseholdInput $input, ?User $actor = null): string
    {
        $needsActor = array_filter($input->members, fn ($member): bool => $member->groupIds !== [] || $member->newGroups !== [] || $member->plusOneAllowed) !== [];

        if ($needsActor && ! $actor instanceof User) {
            throw new InvalidArgumentException('Adding people to groups or granting a plus-one needs an actor.');
        }

        return ($this->serialized)(CountRemainingGuestSlots::LOCK, function () use ($input, $actor): string {
            if (count($input->members) > ($this->remaining)()) {
                throw GuestLimitReached::for(CountRemainingGuestSlots::maxPeople());
            }

            $household = new Household;
            $household->fill(['name' => $input->name, 'email' => $input->email, 'phone' => $input->phone, 'address' => $input->address]);
            $household->save();

            $groupIds = [];
            $newGroups = [];
            $plusOnes = [];

            foreach ($input->members as $member) {
                $person = new Person;
                $person->fill([
                    'first_name' => $member->firstName,
                    'last_name' => $member->lastName,
                    'kind' => $member->kind,
                    'email' => $member->email,
                    'phone' => $member->phone,
                ]);
                $person->household_id = $household->id;
                $person->save();

                if ($member->groupIds !== []) {
                    $groupIds[$person->id] = $member->groupIds;
                }

                if ($member->newGroups !== []) {
                    $newGroups[$person->id] = $member->newGroups;
                }

                if ($member->plusOneAllowed) {
                    $plusOnes[] = $person->id;
                }
            }

            if ($actor instanceof User) {
                if ($groupIds !== [] || $newGroups !== []) {
                    ($this->groups)($actor, $groupIds, $newGroups);
                }

                ($this->plusOne)($actor, $plusOnes);
            }

            return $household->id;
        });
    }
}
