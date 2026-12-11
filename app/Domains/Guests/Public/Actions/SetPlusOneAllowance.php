<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Exceptions\GuestsEditRefused;
use App\Domains\Guests\Public\Exceptions\PlusOneRefused;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : accorde ou retire à une personne du mariage du contexte le droit de venir accompagnée (32c1). `guests.edit`
 * est vérifié ici (défense en profondeur) ; la personne est relue dans le mariage du contexte (inconnue ou d'un autre mariage :
 * `ModelNotFoundException`, S5). Retirer l'accord alors que son +1 existe est refusé (`PlusOneRefused`, rien n'est écrit) : on
 * ne supprime jamais un invité par effet de bord. Un +1 ne peut pas lui-même amener un +1. Sans changement, rien n'est écrit
 * ni journalisé ; sinon le journal note le fait (accordé ou retiré), jamais le nom. Utilisable aussi dans la transaction
 * de création d'une personne ou d'un foyer (par `PlusOneOnCreate`), sous le même verrou que la saisie du +1.
 *
 * @throws GuestsEditRefused
 * @throws ModelNotFoundException
 * @throws PlusOneRefused
 */
final readonly class SetPlusOneAllowance
{
    public const string LOCK = 'plus-one';

    public function __construct(private SerializedPerWedding $serialized, private ResolvePermissions $permissions, private RecordAuditEvent $audit) {}

    public function __invoke(User $actor, string $personId, bool $allowed): void
    {
        if (! ($this->permissions)($actor)->has(Permission::GuestsEdit)) {
            throw GuestsEditRefused::notAllowed();
        }

        $personId = SetPersonEventException::personId($personId);

        ($this->serialized)(self::LOCK, function () use ($actor, $personId, $allowed): void {
            $person = Person::query()->findOrFail($personId);

            if ($person->plus_one_allowed === $allowed) {
                return;
            }

            if ($allowed && $person->plus_one_of !== null) {
                throw PlusOneRefused::isPlusOne();
            }

            if (! $allowed && Person::query()->where('plus_one_of', $person->id)->exists()) {
                throw PlusOneRefused::hasPlusOne();
            }

            $person->plus_one_allowed = $allowed;
            $person->save();

            ($this->audit)(AuditAction::PlusOneAllowanceSet, $actor, $person, ['allowed' => $allowed]);
        });
    }
}
