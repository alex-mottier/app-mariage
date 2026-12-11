<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\GrantSubject;
use App\Domains\Access\Internal\PermissionResolver;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\GrantSource;
use App\Domains\Access\Public\Permission;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Action : accorde une permission à une personne **ou** à un groupe du mariage du contexte (S9). Deux règles, sans
 * exception (l'admin de la plateforme n'en est pas exempt) :
 *
 * - on n'accorde que ce qu'on a soi-même (préréglage, grants directs et de groupes) ;
 * - on ne modifie jamais ses propres droits : ni sa personne, ni un groupe dont on fait partie.
 *
 * La personne ou le groupe est cherché dans le mariage du contexte (un id d'un autre mariage est introuvable). Idempotent.
 * Il faut `team.manage` (vérifié ici, défense en profondeur, m34 : l'API mobile réutilisera l'Action) ; la Policy de la
 * route d'équipe (tâche 55) décide en plus qui ouvre l'écran.
 *
 * Course entre le garde et l'écriture (m63) : les droits de l'acteur, le groupe (ligne verrouillée par `lockForUpdate`, comme
 * dans `AddPeopleToGroup`) et ses membres sont relus dans la transaction qui écrit le grant. Journal d'audit (S12, tâche 21) :
 * l'octroi est journalisé dans la transaction, et chaque refus **après** son annulation (m45 : un refus écrit dans une
 * transaction annulée serait perdu), avec la règle et la permission demandée, sans aucune donnée de la cible.
 */
final readonly class GrantPermission
{
    /** Verrou par mariage commun à toutes les écritures d'équipe (m150) : octroi, retrait de droit, retrait de membre, écriture de foyer. */
    public const string LOCK = 'team';

    public function __construct(private PermissionResolver $resolver, private RecordAuditEvent $audit, private SerializedPerWedding $serialized) {}

    public function __invoke(User $actor, Permission $permission, ?string $personId = null, ?string $groupId = null): void
    {
        if (($personId === null) === ($groupId === null)) {
            throw new \InvalidArgumentException('Grant to exactly one subject: a person or a group.');
        }

        try {
            ($this->serialized)(self::LOCK, fn () => $this->grant($actor, $permission, $personId, $groupId));
        } catch (GrantRefused $refused) {
            ($this->audit)(AuditAction::GrantRefused, $actor, meta: ['rule' => $refused->rule(), 'permission' => $permission]);

            throw $refused;
        } catch (UniqueConstraintViolationException) {
            // Un octroi identique, simultané, a écrit la ligne : l'Action est idempotente.
        }
    }

    private function grant(User $actor, Permission $permission, ?string $personId, ?string $groupId): void
    {
        // Relus sous le verrou : le résultat gardé pour la requête peut être périmé.
        $this->resolver->forget();
        $held = $this->resolver->for($actor);

        if (! $held->has(Permission::TeamManage)) {
            throw GrantRefused::notAllowed();
        }

        if (! $held->has($permission)) {
            throw GrantRefused::notHeld();
        }

        $subject = GrantSubject::resolve($actor, $personId, $groupId);

        if (Grant::query()->where($subject->column())->where('permission', $permission->value)->exists()) {
            return;
        }

        $grant = new Grant;
        $grant->forceFill([...$subject->column(), 'permission' => $permission, 'source' => GrantSource::Manual, 'locked' => false]);
        $grant->save();

        $this->resolver->forget();

        ($this->audit)(AuditAction::GrantAdded, $actor, $subject->target, ['permission' => $permission, 'source' => GrantSource::Manual]);
    }
}
