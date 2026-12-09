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
 * Action : remplace le lien d'invitation d'un foyer. Le lien actif est révoqué (il cesse de fonctionner aussitôt, sa ligne
 * est gardée) et un nouveau lien est créé, dans la même transaction. Sans lien actif, crée simplement un lien. Foyer
 * inconnu ou d'un autre mariage : `ModelNotFoundException` (404, S5). Jamais le jeton dans le journal (S2, m47).
 *
 * @throws ModelNotFoundException
 */
final readonly class RegenerateInvitationLink
{
    public function __construct(private InvitationLinkIssuer $links, private RecordAuditEvent $audit, private Atomically $atomically) {}

    public function __invoke(User $actor, string $householdId): void
    {
        ($this->atomically)(function () use ($actor, $householdId): void {
            $household = $this->links->household($householdId);

            $this->links->revoke($household);
            $this->links->create($household);
            ($this->audit)(AuditAction::InvitationLinkRegenerated, $actor, $household);
        });
    }
}
