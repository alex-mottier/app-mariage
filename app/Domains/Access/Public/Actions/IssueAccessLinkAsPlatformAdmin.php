<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\AccessLinkWriter;
use App\Domains\Access\Internal\InvitationToken;
use App\Domains\Access\Public\Data\IssuedAccessLink;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\Actions\RecordPlatformAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Database\Atomically;
use App\Support\Tenancy\WeddingContext;
use DateInterval;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Action de la console plateforme (S1, S11) : émet un lien d'accès à usage unique dans un mariage, tout préréglage permis
 * (seule porte du préréglage `Couple`, m270). `$admin` est le compte que le garde de la console a authentifié ; il est
 * revérifié ici (défense en profondeur). Le contournement du scope est noté dans le journal d'audit du mariage (`by_platform_admin`) et dans celui de la
 * plateforme (le mariage pour sujet, avec l'IP et le user-agent de `$request`, obligatoire : c'est la trace clé de S11, m316), dans la même transaction que l'écriture : pas
 * de lien sans trace. Le lien encore en attente du même préréglage est annulé et audité (m317). Le jeton n'est jamais journalisé et n'est rendu qu'une fois.
 *
 * @throws AuthorizationException
 * @throws InvalidArgumentException durée hors bornes
 */
final readonly class IssueAccessLinkAsPlatformAdmin
{
    public function __construct(
        private AccessLinkWriter $links,
        private WeddingContext $context,
        private RecordAuditEvent $audit,
        private RecordPlatformAuditEvent $platformAudit,
        private Atomically $atomically,
    ) {}

    public function __invoke(User $admin, Wedding $wedding, MembershipPreset $preset, DateInterval $validFor, Request $request): IssuedAccessLink
    {
        if (! $admin->is_platform_admin) {
            throw new AuthorizationException;
        }

        return ($this->atomically)(function () use ($admin, $wedding, $preset, $validFor, $request): IssuedAccessLink {
            $token = InvitationToken::generate();

            $invitation = $this->context->run($wedding, function () use ($admin, $preset, $validFor, $token) {
                // Un nouveau lien remplace le précédent encore en attente du même préréglage (22c3, m317) : jamais deux liens vivants.
                foreach ($this->links->revokePending($preset) as $revoked) {
                    ($this->audit)(AuditAction::AccessLinkRevoked, $admin, $revoked, ['preset' => $preset], byPlatformAdmin: true);
                }

                $invitation = $this->links->create($admin, $preset, $validFor, $token);
                ($this->audit)(AuditAction::AccessLinkIssued, $admin, $invitation, ['preset' => $preset], byPlatformAdmin: true);

                return $invitation;
            });
            ($this->platformAudit)(PlatformAuditAction::AccessLinkIssued, $request, $admin, ['wedding' => $wedding->id]);

            return new IssuedAccessLink($invitation->id, $token, $invitation->expires_at);
        });
    }
}
