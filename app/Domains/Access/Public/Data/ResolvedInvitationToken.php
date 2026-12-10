<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use DateTimeInterface;

/**
 * Ce que dit un jeton d'invitation : le lien, le foyer, son mariage et l'état de révocation. Aucun jeton, aucune empreinte. Le
 * consommateur (échange du jeton contre une session, tâche 31a) refuse un lien révoqué et ouvre ensuite le contexte du
 * mariage pour relire le foyer (il peut avoir été supprimé).
 */
final readonly class ResolvedInvitationToken
{
    public function __construct(
        public string $householdId,
        public string $weddingId,
        public ?DateTimeInterface $revokedAt,
        public string $linkId,
    ) {}

    public function isActive(): bool
    {
        return $this->revokedAt === null;
    }
}
