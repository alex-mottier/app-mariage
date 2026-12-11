<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\GrantSubject;
use App\Domains\Access\Internal\PermissionResolver;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : retire un grant d'une personne **ou** d'un groupe du mariage du contexte (S9, m35, m46). Les règles de l'octroi,
 * en miroir, sans exception (l'admin de la plateforme n'en est pas exempt) :
 *
 * - il faut `team.manage` (vérifié ici, défense en profondeur, m34) ;
 * - on ne retire que ce qu'on a soi-même ;
 * - on ne modifie jamais ses propres droits : ni sa personne, ni un groupe dont on fait partie ;
 * - on ne retire jamais un grant direct du dernier des mariés (la personne liée au seul compte `Couple`). Un grant de groupe se
 *   retire même si le groupe contient le marié : son préréglage porte déjà tout, le retrait ne lui ôte rien.
 *
 * Seul un grant est retiré : le préréglage de l'appartenance reste. Retirer un grant absent est sans effet (idempotent). La
 * personne ou le groupe inconnu, ou d'un autre mariage : `ModelNotFoundException` (404, S5). Le groupe est verrouillé et les
 * droits relus dans la transaction (m63) ; le retrait est journalisé (`GrantRemoved`) dans la transaction, chaque refus
 * (`GrantRefused`, règle et permission seulement, jamais la cible) après son annulation (m45). Le résolveur oublie le résultat
 * gardé pour la requête (m30).
 *
 * @throws GrantRefused
 * @throws ModelNotFoundException
 */
final readonly class RevokePermission
{
    public function __construct(private PermissionResolver $resolver, private RecordAuditEvent $audit, private SerializedPerWedding $serialized) {}

    public function __invoke(User $actor, Permission $permission, ?string $personId = null, ?string $groupId = null): void
    {
        if (($personId === null) === ($groupId === null)) {
            throw new \InvalidArgumentException('Revoke from exactly one subject: a person or a group.');
        }

        try {
            ($this->serialized)(GrantPermission::LOCK, fn () => $this->revoke($actor, $permission, $personId, $groupId));
        } catch (GrantRefused $refused) {
            ($this->audit)(AuditAction::GrantRefused, $actor, meta: ['rule' => $refused->rule(), 'permission' => $permission]);

            throw $refused;
        }
    }

    private function revoke(User $actor, Permission $permission, ?string $personId, ?string $groupId): void
    {
        $this->resolver->forget();
        $held = $this->resolver->for($actor);

        if (! $held->has(Permission::TeamManage)) {
            throw GrantRefused::notAllowed();
        }

        if (! $held->has($permission)) {
            throw GrantRefused::notHeld();
        }

        $subject = GrantSubject::resolve($actor, $personId, $groupId);

        if ($subject->isLastCouple()) {
            throw GrantRefused::lastCouple();
        }

        $removed = Grant::query()->where($subject->column())->where('permission', $permission->value)->get();

        foreach ($removed as $grant) {
            $grant->delete();
        }

        $this->resolver->forget();

        if ($removed->isNotEmpty()) {
            ($this->audit)(AuditAction::GrantRemoved, $actor, $subject->target, ['permission' => $permission]);
        }
    }
}
