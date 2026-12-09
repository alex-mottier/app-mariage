<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Support\Tenancy\SerializedPerWedding;

/**
 * Action : crée un foyer et ses membres dans le mariage du contexte (S5 : `wedding_id` vient du contexte, jamais de la
 * demande). Refuse, sans rien écrire, si le plafond de personnes du mariage serait dépassé (m58). Le contrôle du plafond est sérialisé par mariage (verrou consultatif, m60). Renvoie l'identifiant du foyer.
 *
 * @throws GuestLimitReached
 */
final readonly class CreateHousehold
{
    public function __construct(private SerializedPerWedding $serialized, private CountRemainingGuestSlots $remaining) {}

    public function __invoke(HouseholdInput $input): string
    {
        return ($this->serialized)(CountRemainingGuestSlots::LOCK, function () use ($input): string {
            if (count($input->members) > ($this->remaining)()) {
                throw GuestLimitReached::for(CountRemainingGuestSlots::maxPeople());
            }

            $household = new Household;
            $household->fill(['name' => $input->name, 'email' => $input->email, 'phone' => $input->phone]);
            $household->save();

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
            }

            return $household->id;
        });
    }
}
