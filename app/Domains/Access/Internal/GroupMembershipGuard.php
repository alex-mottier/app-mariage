<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Models\User;

/**
 * Règles communes à l'ajout et au retrait de personnes d'un groupe (S9, m34, m35), appliquées dans l'Action elle-même
 * (défense en profondeur : l'API mobile réutilisera les Actions sans passer par la route) :
 *
 * - l'acteur a `guests.edit` ;
 * - l'acteur ne touche jamais à son propre rattachement (sa personne), même pour un groupe sans grant ;
 * - un groupe porteur de grants exige en plus `team.manage`, comme `GrantPermission` (m64) : ajouter ou retirer revient
 *   à accorder ou ôter ces droits. Un groupe sans grant reste géré avec `guests.edit` seul ;
 * - le groupe ne porte que des permissions que l'acteur a lui-même (ajouter donne ces droits, retirer les ôte).
 *
 * Chaque refus est journalisé avant d'être levé, avec la règle seulement : jamais la personne ni le groupe visés (m37).
 * Le garde ne s'exécute jamais dans une transaction : un refus écrit dans une transaction annulée serait perdu (m45).
 */
final readonly class GroupMembershipGuard
{
    public function __construct(private PermissionResolver $resolver, private RecordAuditEvent $audit) {}

    /**
     * @param  list<string>  $personIds
     *
     * @throws GrantRefused
     */
    public function authorize(User $actor, Group $group, array $personIds): void
    {
        $held = $this->resolver->for($actor);

        if (! $held->has(Permission::GuestsEdit)) {
            $this->refuse($actor, 'not_allowed');

            throw GrantRefused::notAllowed();
        }

        $actorPersonId = Membership::query()->where('user_id', $actor->getKey())->value('person_id');

        if (is_string($actorPersonId) && in_array(strtolower($actorPersonId), array_map(strtolower(...), $personIds), true)) {
            $this->refuse($actor, 'own_rights');

            throw GrantRefused::ownRights();
        }

        $grants = Grant::query()->where('group_id', $group->getKey())->get();

        if ($grants->isNotEmpty() && ! $held->has(Permission::TeamManage)) {
            $this->refuse($actor, 'not_allowed');

            throw GrantRefused::notAllowed();
        }

        foreach ($grants as $grant) {
            // Une permission hors catalogue n'est jamais accordée (résolveur) : elle ne bloque pas l'opération.
            $carried = Permission::tryFrom($grant->permissionValue());

            if ($carried !== null && ! $held->has($carried)) {
                $this->refuse($actor, 'not_held');

                throw GrantRefused::notHeld();
            }
        }
    }

    private function refuse(User $actor, string $rule): void
    {
        ($this->audit)(AuditAction::GroupMemberRefused, $actor, meta: ['rule' => $rule]);
    }
}
