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
 * Action : crée le lien d'invitation d'un foyer du mariage du contexte, s'il n'en a pas d'actif (sinon ne change rien et
 * ne journalise rien). Foyer inconnu ou d'un autre mariage : `ModelNotFoundException` (404, S5). Le jeton n'est jamais
 * renvoyé ni journalisé (S2, m47) : le foyer est le sujet de l'événement. L'appelant autorise (`guests.edit`).
 *
 * @throws ModelNotFoundException
 */
final readonly class IssueInvitationLink
{
    public function __construct(private InvitationLinkIssuer $links, private RecordAuditEvent $audit, private Atomically $atomically) {}

    public function __invoke(User $actor, string $householdId): void
    {
        ($this->atomically)(function () use ($actor, $householdId): void {
            $household = $this->links->household($householdId);

            if ($this->links->activeLink($household) !== null) {
                return;
            }

            $this->links->create($household);
            ($this->audit)(AuditAction::InvitationLinkCreated, $actor, $household);
        });
    }
}
