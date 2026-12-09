<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\InvitationLinkIssuer;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Models\User;
use App\Support\Database\Atomically;

/**
 * Action : « Copier le lien ». Rend l'adresse du lien actif du foyer et journalise chaque copie (foyer pour sujet, `meta`
 * vide : jamais le jeton ni son empreinte, S2, S12), car l'adresse ouvre la session du foyer. Sans lien actif, foyer inconnu
 * ou d'un autre mariage : `null`, rien n'est journalisé (S5).
 */
final readonly class CopyInvitationLink
{
    public function __construct(
        private InvitationLinkIssuer $links,
        private RevealInvitationLink $reveal,
        private RecordAuditEvent $audit,
        private Atomically $atomically,
    ) {}

    public function __invoke(User $actor, string $householdId): ?string
    {
        return ($this->atomically)(function () use ($actor, $householdId): ?string {
            $url = ($this->reveal)($householdId);

            if ($url !== null) {
                ($this->audit)(AuditAction::InvitationLinkRevealed, $actor, $this->links->household($householdId));
            }

            return $url;
        });
    }
}
