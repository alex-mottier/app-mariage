<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\InvitationLinkIssuer;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Models\User;
use App\Support\Database\Atomically;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : révoque le lien d'invitation actif d'un foyer du mariage du contexte : il cesse de fonctionner aussitôt. Sans
 * lien actif, ne change rien et ne journalise rien. Foyer inconnu ou d'un autre mariage : `ModelNotFoundException` (404,
 * S5). Jamais le jeton dans le journal (S2, m47).
 *
 * @throws ModelNotFoundException
 */
final readonly class RevokeInvitationLink
{
    public function __construct(private InvitationLinkIssuer $links, private RecordAuditEvent $audit, private Atomically $atomically) {}

    public function __invoke(User $actor, string $householdId): void
    {
        ($this->atomically)(function () use ($actor, $householdId): void {
            $household = $this->links->household($householdId);

            if ($this->links->revoke($household)) {
                ($this->audit)(AuditAction::InvitationLinkRevoked, $actor, $household);
            }
        });
    }
}
