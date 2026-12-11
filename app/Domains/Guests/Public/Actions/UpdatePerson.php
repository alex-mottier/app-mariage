<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Data\PersonInput;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : modifie le nom, le type et le contact d'une personne du mariage du contexte, `guests.edit` vérifié ici (défense en
 * profondeur, en plus de la route). Le foyer de la personne ne change pas (`householdId` de la demande est ignoré). Une
 * personne inconnue, supprimée ou d'un autre mariage lève `ModelNotFoundException` (404, aucun oracle d'existence, S5).
 *
 * @throws GrantRefused
 * @throws ModelNotFoundException
 */
final readonly class UpdatePerson
{
    public function __construct(private ResolvePermissions $permissions) {}

    public function __invoke(User $actor, string $personId, PersonInput $input): void
    {
        if (! ($this->permissions)($actor)->has(Permission::GuestsEdit)) {
            throw GrantRefused::notAllowed();
        }

        $person = Person::query()->findOrFail($personId);
        $person->fill([
            'first_name' => $input->firstName,
            'last_name' => $input->lastName,
            'kind' => $input->kind,
            'email' => $input->email,
            'phone' => $input->phone,
        ]);
        $person->save();
    }
}
