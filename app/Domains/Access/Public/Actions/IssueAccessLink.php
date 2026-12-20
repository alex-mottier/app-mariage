<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\AccessLinkWriter;
use App\Domains\Access\Internal\InvitationToken;
use App\Domains\Access\Public\Data\IssuedAccessLink;
use App\Domains\Access\Public\Exceptions\AccessLinkRefused;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Models\User;
use App\Support\Database\Atomically;
use DateInterval;
use InvalidArgumentException;

/**
 * Action : émet un lien d'accès à usage unique dans le mariage du contexte, avec un préréglage et une durée de validité
 * (1 seconde à 30 jours). Le préréglage `Couple` est refusé ici (`couple_only`) : il ne s'émet que par
 * `IssueAccessLinkAsPlatformAdmin` (S11, m270). Le jeton n'est rendu qu'une fois, dans le résultat ; il n'est ni stocké ni
 * journalisé (S1) : l'événement d'audit a le lien pour sujet et le préréglage pour seule donnée. L'appelant autorise
 * (droit de gérer l'équipe) ; on n'accorde que ce qu'on a est à sa charge (tâche 55c).
 *
 * @throws AccessLinkRefused
 * @throws InvalidArgumentException durée hors bornes
 */
final readonly class IssueAccessLink
{
    public function __construct(private AccessLinkWriter $links, private RecordAuditEvent $audit, private Atomically $atomically) {}

    public function __invoke(User $actor, MembershipPreset $preset, DateInterval $validFor): IssuedAccessLink
    {
        if ($preset === MembershipPreset::Couple) {
            throw AccessLinkRefused::coupleOnly();
        }

        return ($this->atomically)(function () use ($actor, $preset, $validFor): IssuedAccessLink {
            $token = InvitationToken::generate();
            $invitation = $this->links->create($actor, $preset, $validFor, $token);
            ($this->audit)(AuditAction::AccessLinkIssued, $actor, $invitation, ['preset' => $preset]);

            return new IssuedAccessLink($invitation->id, $token, $invitation->expires_at);
        });
    }
}
