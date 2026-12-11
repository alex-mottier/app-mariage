<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Internal\PermissionResolver;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Access\Public\Permission;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : retire un compte de l'équipe du mariage du contexte (S9). Les règles, sans exception (l'admin de la plateforme
 * n'en est pas exempt) :
 *
 * - il faut `team.manage` (vérifié ici, défense en profondeur, m34) ;
 * - on ne retire jamais sa propre appartenance ;
 * - on ne retire que quelqu'un dont tous les droits sont aussi les siens (miroir de l'octroi : un co-organisateur ne retire pas
 *   un marié) ;
 * - on ne retire jamais le dernier marié.
 *
 * L'appartenance est supprimée avec les grants directs de sa personne : l'accès au mariage est relu à chaque requête
 * (`CanAccessWedding`), donc le compte est coupé dès sa prochaine requête, sur tous ses appareils, sans toucher à ses
 * sessions sur ses autres mariages. La personne reste dans la liste des invités. Une appartenance inconnue ou d'un autre
 * mariage : `ModelNotFoundException` (404, S5).
 *
 * Toute écriture d'équipe est sérialisée par mariage (m150) : les droits de l'acteur sont relus sous le verrou. Le retrait est
 * journalisé (`MemberRemoved`, l'appartenance pour sujet, aucune donnée du compte) dans la transaction, chaque refus (règle
 * seulement) après son annulation (m45).
 *
 * @throws GrantRefused
 * @throws ModelNotFoundException
 */
final readonly class RemoveMember
{
    public function __construct(private PermissionResolver $resolver, private RecordAuditEvent $audit, private SerializedPerWedding $serialized) {}

    public function __invoke(User $actor, string $membershipId): void
    {
        try {
            ($this->serialized)(GrantPermission::LOCK, fn () => $this->remove($actor, $membershipId));
        } catch (GrantRefused $refused) {
            ($this->audit)(AuditAction::GrantRefused, $actor, meta: ['rule' => $refused->rule()]);

            throw $refused;
        }
    }

    private function remove(User $actor, string $membershipId): void
    {
        $this->resolver->forget();
        $held = $this->resolver->for($actor);

        if (! $held->has(Permission::TeamManage)) {
            throw GrantRefused::notAllowed();
        }

        $membership = Membership::query()->whereKey($membershipId)->lockForUpdate()->firstOrFail();

        if ($membership->user_id === $actor->id) {
            throw GrantRefused::ownRights();
        }

        if ($membership->preset === MembershipPreset::Couple && Membership::query()->where('preset', MembershipPreset::Couple->value)->count() === 1) {
            throw GrantRefused::lastCouple();
        }

        $target = $membership->user;

        if ($target !== null) {
            foreach ($this->resolver->for($target)->all() as $permission) {
                if (! $held->has($permission)) {
                    throw GrantRefused::notHeld();
                }
            }
        }

        if ($membership->person_id !== null) {
            foreach (Grant::query()->where('person_id', $membership->person_id)->get() as $grant) {
                $grant->delete();
            }
        }

        $membership->delete();
        $this->resolver->forget();

        ($this->audit)(AuditAction::MemberRemoved, $actor, $membership);
    }
}
