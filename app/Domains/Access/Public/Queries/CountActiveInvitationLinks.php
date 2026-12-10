<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\InvitationLink;

/**
 * Query : combien de foyers du mariage du contexte ont un lien d'invitation actif. Ne lit ni ne déchiffre aucun jeton (le
 * PDF des QR s'en sert pour refuser une demande sans lien, tâche 29).
 */
final readonly class CountActiveInvitationLinks
{
    public function __invoke(): int
    {
        return InvitationLink::query()->whereNull('revoked_at')->count();
    }
}
