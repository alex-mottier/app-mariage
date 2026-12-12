<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Domains\Access\Public\Actions\GrantPermission;
use App\Domains\Access\Public\Data\PermissionSet;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use Closure;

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
 * Course entre le garde et l'écriture (m63) : `guarded()` verrouille la ligne du groupe (`lockForUpdate`), relit les droits
 * de l'acteur et les grants du groupe sous ce verrou, puis écrit dans la même transaction. Un octroi simultané sur ce groupe
 * attend la fin de l'écriture, et inversement.
 *
 * Course entre l'équipe et les groupes (m190) : `guarded()` prend d'abord le verrou d'équipe du mariage, celui de
 * `GrantPermission`, `RevokePermission` et `RemoveMember`. Sans lui, A qui retire B de l'équipe et B qui retire A d'un groupe
 * porteur de `team.manage` lisaient chacun des droits encore entiers et se coupaient mutuellement. Le verrou est réentrant
 * sous `UpdateHousehold` et sous `CreateGroup`. Ordre unique de tous les chemins : `guests` > `team` > `groups`, jamais
 * l'inverse (`CreateGroup` prend `team` avant `groups`), sans quoi deux écritures croisées s'interbloqueraient. Chaque refus est journalisé **après** l'annulation de la transaction, avec la
 * règle seulement : jamais la personne ni le groupe visés (m37, m45).
 */
final readonly class GroupMembershipGuard
{
    public function __construct(private PermissionResolver $resolver, private RecordAuditEvent $audit, private SerializedPerWedding $serialized) {}

    /**
     * Exécute `$write` sur le groupe verrouillé si les règles tiennent ; sinon rien n'est écrit, le refus est journalisé et levé.
     *
     * @template T
     *
     * @param  list<string>  $personIds
     * @param  Closure(Group): T  $write
     * @return T
     *
     * @throws GrantRefused
     */
    public function guarded(User $actor, Group $group, array $personIds, Closure $write): mixed
    {
        try {
            return ($this->serialized)(GrantPermission::LOCK, function () use ($actor, $group, $personIds, $write): mixed {
                $locked = Group::query()->whereKey($group->getKey())->lockForUpdate()->firstOrFail();

                // Les droits de l'acteur sont relus sous le verrou : le résultat gardé pour la requête peut être périmé.
                $this->resolver->forget();
                $this->check($actor, $locked, $personIds);

                return $write($locked);
            });
        } catch (GrantRefused $refused) {
            $this->record($actor, $refused);

            throw $refused;
        }
    }

    /**
     * Règles qui ne dépendent d'aucun groupe : un groupe tout neuf ne porte aucun grant. Sert à `CreateGroupWithPeople`, qui
     * vérifie avant de créer (m127). Journalise et lève, hors transaction.
     *
     * @param  list<string>  $personIds
     *
     * @throws GrantRefused
     */
    public function authorizeNewGroup(User $actor, array $personIds): void
    {
        $this->resolver->forget();

        try {
            $this->checkBasics($actor, $personIds);
        } catch (GrantRefused $refused) {
            $this->record($actor, $refused);

            throw $refused;
        }
    }

    /** Journalise un refus déjà levé (hors transaction) : la règle seulement. */
    public function record(User $actor, GrantRefused $refused): void
    {
        ($this->audit)(AuditAction::GroupMemberRefused, $actor, meta: ['rule' => $refused->rule()]);
    }

    /**
     * @param  list<string>  $personIds
     *
     * @throws GrantRefused
     */
    private function check(User $actor, Group $group, array $personIds): void
    {
        $held = $this->checkBasics($actor, $personIds);
        $grants = Grant::query()->where('group_id', $group->getKey())->get();

        if ($grants->isNotEmpty() && ! $held->has(Permission::TeamManage)) {
            throw GrantRefused::notAllowed();
        }

        foreach ($grants as $grant) {
            // Une permission hors catalogue n'est jamais accordée (résolveur) : elle ne bloque pas l'opération.
            $carried = Permission::tryFrom($grant->permissionValue());

            if ($carried !== null && ! $held->has($carried)) {
                throw GrantRefused::notHeld();
            }
        }
    }

    /**
     * @param  list<string>  $personIds
     *
     * @throws GrantRefused
     */
    private function checkBasics(User $actor, array $personIds): PermissionSet
    {
        $held = $this->resolver->for($actor);

        if (! $held->has(Permission::GuestsEdit)) {
            throw GrantRefused::notAllowed();
        }

        $actorPersonId = Membership::query()->where('user_id', $actor->getKey())->value('person_id');

        if (is_string($actorPersonId) && in_array(strtolower($actorPersonId), array_map(strtolower(...), $personIds), true)) {
            throw GrantRefused::ownRights();
        }

        return $held;
    }
}
