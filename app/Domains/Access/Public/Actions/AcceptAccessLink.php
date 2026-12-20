<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\AccountInvitation;
use App\Domains\Access\Internal\AccountInvitationIndex;
use App\Domains\Access\Internal\InvitationToken;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Internal\PermissionResolver;
use App\Domains\Access\Public\Exceptions\AccessLinkRefused;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Access\Public\Permission;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Models\User;
use App\Support\Database\Atomically;
use App\Support\Tenancy\SerializedPerWedding;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Support\Facades\Date;

/**
 * Action : le compte connecté ouvre un lien d'accès et rejoint le mariage avec le préréglage du lien (S1, S5, S11). Le
 * jeton désigne le mariage (il n'y a pas encore de contexte) ; si l'appelant connaît le mariage attendu (`$weddingId`), un
 * lien d'un autre mariage est refusé. Jeton mal formé, inconnu, expiré, déjà utilisé ou d'un autre mariage : un seul refus
 * (`AccessLinkRefused::unusable`, aucun oracle), sans aucune écriture.
 *
 * Consommation atomique : une seule instruction `UPDATE … WHERE consumed_at IS NULL AND expires_at > now`, dont le
 * nombre de lignes touchées dit qui a gagné ; deux acceptations simultanées, une seule réussit. L'appartenance, la
 * consommation et l'audit s'écrivent dans la même transaction. Un compte déjà membre est refusé
 * (`AccessLinkRefused::alreadyMember`) sans consommer le lien ni écrire d'audit : aucune montée de droits, et le lien reste
 * pour son destinataire. Le jeton n'est jamais journalisé. La limite de
 * débit, la session et la route sont à la charge de l'appelant (22c3, 55c).
 *
 * Lien de co-organisateur (55c1) : revérifié sous verrou, voir `assertStillGrantable` ; un lien révoqué (`revoked_at`) est
 * refusé comme un lien inconnu ; un lien expiré est inscrit au journal par `RecordExpiredAccessLinks`.
 *
 * Renvoie le mariage rejoint (pour y arriver) ; le jeton ne sert qu'à le désigner.
 *
 * @throws AccessLinkRefused
 */
final readonly class AcceptAccessLink
{
    public function __construct(
        private WeddingContext $context,
        private EnsureMembership $membership,
        private RecordAuditEvent $audit,
        private Atomically $atomically,
        private SerializedPerWedding $serialized,
        private PermissionResolver $resolver,
        private RecordExpiredAccessLinks $expired,
    ) {}

    public function __invoke(User $user, string $token, ?string $weddingId = null): Wedding
    {
        if (! InvitationToken::hasValidShape($token)) {
            throw AccessLinkRefused::unusable();
        }

        $hash = InvitationToken::hash($token);
        $ref = AccountInvitationIndex::query()->where('token_hash', $hash)->first();

        if ($ref === null || ! hash_equals($ref->token_hash, $hash) || ($weddingId !== null && $ref->wedding_id !== $weddingId)) {
            throw AccessLinkRefused::unusable();
        }

        $wedding = Wedding::query()->find($ref->wedding_id);

        if (! $wedding instanceof Wedding) {
            throw AccessLinkRefused::unusable();
        }

        try {
            ($this->atomically)(fn () => $this->context->run($wedding, fn () => $this->consume($user, $wedding, $ref->id)));
        } catch (AccessLinkRefused $refused) {
            // Un lien expiré est inscrit au journal, une fois, après l'annulation de la transaction (m45). Le refus reste le même.
            if ($refused->rule() === 'unusable') {
                ($this->expired)($wedding);
            }

            throw $refused;
        }

        return $wedding;
    }

    /**
     * Sous les verrous du mariage : `guests` puis `team` quand le lien vise une personne, `team` seul sinon (m192, même ordre
     * que partout ailleurs). L'appartenance, la liaison à la personne, la consommation et l'audit sont dans la même transaction.
     */
    private function consume(User $user, Wedding $wedding, string $invitationId): void
    {
        $invitation = AccountInvitation::query()->find($invitationId);

        if (! $invitation instanceof AccountInvitation) {
            throw AccessLinkRefused::unusable();
        }

        $write = fn () => ($this->serialized)(GrantPermission::LOCK, fn () => $this->write($user, $wedding, $invitation));

        $invitation->person_id === null ? $write() : ($this->serialized)(CountRemainingGuestSlots::LOCK, $write);
    }

    private function write(User $user, Wedding $wedding, AccountInvitation $invitation): void
    {
        // Déjà membre : refus sans consommer, le lien reste utilisable par son vrai destinataire et le journal
        // n'affirme pas une arrivée qui n'a pas eu lieu. Pas un oracle : la personne est déjà dans le mariage.
        if (Membership::query()->where('user_id', $user->id)->exists()) {
            throw AccessLinkRefused::alreadyMember();
        }

        $now = Date::now();
        $won = AccountInvitation::query()
            ->whereKey($invitation->id)
            ->whereNull('consumed_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', $now)
            ->update(['consumed_at' => $now, 'consumed_by' => $user->id, 'updated_at' => $now]);

        if ($won !== 1) {
            throw AccessLinkRefused::unusable();
        }

        $this->assertStillGrantable($invitation);
        ($this->membership)($wedding, $user, $invitation->preset);

        if ($invitation->person_id !== null) {
            $membership = Membership::query()->where('user_id', $user->id)->firstOrFail();
            $membership->person_id = $invitation->person_id;
            $membership->save();
            $this->resolver->forget();
        }

        ($this->audit)(AuditAction::AccessLinkAccepted, $user, $invitation, ['preset' => $invitation->preset]);
    }

    /**
     * Un lien de co-organisateur ne donne jamais plus que ce que son invitant détient **à l'acceptation** (S9, m191) : son
     * droit `team.manage`, le préréglage plus les droits de la personne visée (qui n'est liée à aucun autre compte). Sinon
     * le lien est inutilisable (même refus, aucun oracle) et la transaction est annulée. Un lien `Couple` (console) n'a pas d'invitant membre.
     */
    private function assertStillGrantable(AccountInvitation $invitation): void
    {
        if (! in_array($invitation->preset, MembershipPreset::invitable(), true)) {
            return;
        }

        $inviter = User::query()->find($invitation->created_by);

        if (! $inviter instanceof User) {
            throw AccessLinkRefused::unusable();
        }

        $this->resolver->forget();
        $held = $this->resolver->for($inviter);

        if (! $held->has(Permission::TeamManage)) {
            throw AccessLinkRefused::unusable();
        }

        if ($invitation->person_id !== null && Membership::query()->where('person_id', $invitation->person_id)->exists()) {
            throw AccessLinkRefused::unusable();
        }

        foreach ($this->resolver->effective($invitation->preset, $invitation->person_id)->all() as $permission) {
            if (! $held->has($permission)) {
                throw AccessLinkRefused::unusable();
            }
        }
    }
}
