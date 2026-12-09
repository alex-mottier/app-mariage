<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : remplace le nom, le contact et les membres d'un foyer du mariage du contexte. Un membre sans identifiant est
 * créé ; un membre existant qui n'est plus dans la demande est supprimé (suppression douce). Un identifiant de foyer ou
 * de membre inconnu, d'un autre mariage ou d'un autre foyer lève `ModelNotFoundException` (404) : aucun oracle d'existence (S5).
 * Le plafond de personnes du mariage s'applique au solde (créés moins supprimés, m58), contrôlé sous le verrou du mariage (m60).
 *
 * @throws ModelNotFoundException
 * @throws GuestLimitReached
 */
final readonly class UpdateHousehold
{
    public function __construct(private SerializedPerWedding $serialized, private CountRemainingGuestSlots $remaining) {}

    public function __invoke(string $householdId, HouseholdInput $input): void
    {
        ($this->serialized)(CountRemainingGuestSlots::LOCK, function () use ($householdId, $input): void {
            $household = Household::query()->findOrFail($householdId);
            $current = $household->people()->get()->keyBy('id');
            $keptIds = [];

            foreach ($input->members as $member) {
                if ($member->id === null) {
                    continue;
                }

                if (! $current->has($member->id)) {
                    throw (new ModelNotFoundException)->setModel(Person::class, [$member->id]);
                }

                $keptIds[] = $member->id;
            }

            $created = count($input->members) - count($keptIds);
            $removed = $current->count() - count($keptIds);

            if ($created - $removed > ($this->remaining)()) {
                throw GuestLimitReached::for(CountRemainingGuestSlots::maxPeople());
            }

            $household->fill(['name' => $input->name, 'email' => $input->email, 'phone' => $input->phone]);
            $household->save();

            foreach ($current as $id => $person) {
                if (! in_array($id, $keptIds, true)) {
                    $person->delete();
                }
            }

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
            }
        });
    }
}
