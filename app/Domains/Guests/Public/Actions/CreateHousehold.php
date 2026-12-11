<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\GroupsOnCreate;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use InvalidArgumentException;

/**
 * Action : crée un foyer et ses membres dans le mariage du contexte (S5 : `wedding_id` vient du contexte, jamais de la
 * demande). Refuse, sans rien écrire, si le plafond de personnes du mariage serait dépassé (m58). Le contrôle du plafond est sérialisé par mariage (verrou consultatif, m60). Renvoie l'identifiant du foyer.
 *
 * Les groupes demandés pour les membres (`groupIds`, 24f) sont posés dans la même transaction par `AddPeopleToGroup` au nom
 * de `$actor` (obligatoire dès qu'un groupe est demandé) : un groupe refusé ou inconnu annule le foyer entier.
 *
 * @throws GuestLimitReached
 * @throws GrantRefused
 * @throws InvalidArgumentException
 */
final readonly class CreateHousehold
{
    public function __construct(private SerializedPerWedding $serialized, private CountRemainingGuestSlots $remaining, private GroupsOnCreate $groups) {}

    public function __invoke(HouseholdInput $input, ?User $actor = null): string
    {
        $wantsGroups = array_filter($input->members, fn ($member): bool => $member->groupIds !== []) !== [];

        if ($wantsGroups && ! $actor instanceof User) {
            throw new InvalidArgumentException('Adding people to groups needs an actor.');
        }

        try {
            return $this->create($input, $wantsGroups ? $actor : null);
        } catch (GrantRefused $refused) {
            if ($actor instanceof User) {
                $this->groups->refused($actor, $refused);
            }

            throw $refused;
        }
    }

    private function create(HouseholdInput $input, ?User $actor): string
    {
        return ($this->serialized)(CountRemainingGuestSlots::LOCK, function () use ($input, $actor): string {
            if (count($input->members) > ($this->remaining)()) {
                throw GuestLimitReached::for(CountRemainingGuestSlots::maxPeople());
            }

            $household = new Household;
            $household->fill(['name' => $input->name, 'email' => $input->email, 'phone' => $input->phone]);
            $household->save();

            $groupIds = [];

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
            }

            if ($groupIds !== [] && $actor instanceof User) {
                ($this->groups)($actor, $groupIds);
            }

            return $household->id;
        });
    }
}
