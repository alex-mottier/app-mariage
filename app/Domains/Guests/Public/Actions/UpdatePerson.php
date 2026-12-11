<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Data\PersonInput;
use App\Domains\Guests\Public\Exceptions\GuestsEditRefused;
use App\Domains\Guests\Public\Exceptions\PlusOneRefused;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : modifie le nom, le type et le contact d'une personne du mariage du contexte, `guests.edit` vérifié ici (défense en
 * profondeur, en plus de la route). Le foyer de la personne ne change pas (`householdId` de la demande est ignoré). Une
 * personne inconnue, supprimée ou d'un autre mariage lève `ModelNotFoundException` (404, aucun oracle d'existence, S5).
 *
 * `plusOneAllowed` non nul accorde ou retire le +1 de la personne, dans la même transaction que le reste (`SetPlusOneAllowance`) : un refus (`PlusOneRefused`) n'écrit rien.
 *
 * @throws GuestsEditRefused
 * @throws ModelNotFoundException
 * @throws PlusOneRefused
 */
final readonly class UpdatePerson
{
    public function __construct(private ResolvePermissions $permissions, private SerializedPerWedding $serialized, private SetPlusOneAllowance $plusOne) {}

    public function __invoke(User $actor, string $personId, PersonInput $input): void
    {
        if (! ($this->permissions)($actor)->has(Permission::GuestsEdit)) {
            throw GuestsEditRefused::notAllowed();
        }

        ($this->serialized)(CountRemainingGuestSlots::LOCK, function () use ($actor, $personId, $input): void {
            $person = Person::query()->findOrFail($personId);
            $person->fill([
                'first_name' => $input->firstName,
                'last_name' => $input->lastName,
                'kind' => $input->kind,
                'email' => $input->email,
                'phone' => $input->phone,
            ]);
            $person->save();

            if ($input->plusOneAllowed !== null) {
                ($this->plusOne)($actor, $person->id, $input->plusOneAllowed);
            }
        });
    }
}
