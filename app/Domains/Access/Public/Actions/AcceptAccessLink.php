<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\AccountInvitation;
use App\Domains\Access\Internal\AccountInvitationIndex;
use App\Domains\Access\Internal\InvitationToken;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Exceptions\AccessLinkRefused;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Database\Atomically;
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

        ($this->atomically)(function () use ($user, $wedding, $ref): void {
            $this->context->run($wedding, function () use ($user, $wedding, $ref): void {
                // Déjà membre : refus sans consommer, le lien reste utilisable par son vrai destinataire et le journal
                // n'affirme pas une arrivée qui n'a pas eu lieu. Pas un oracle : la personne est déjà dans le mariage.
                if (Membership::query()->where('user_id', $user->id)->exists()) {
                    throw AccessLinkRefused::alreadyMember();
                }

                $now = Date::now();
                $won = AccountInvitation::query()
                    ->whereKey($ref->id)
                    ->whereNull('consumed_at')
                    ->where('expires_at', '>', $now)
                    ->update(['consumed_at' => $now, 'consumed_by' => $user->id, 'updated_at' => $now]);

                if ($won !== 1) {
                    throw AccessLinkRefused::unusable();
                }

                $invitation = AccountInvitation::query()->findOrFail($ref->id);
                ($this->membership)($wedding, $user, $invitation->preset);
                ($this->audit)(AuditAction::AccessLinkAccepted, $user, $invitation, ['preset' => $invitation->preset]);
            });
        });

        return $wedding;
    }
}
