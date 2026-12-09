<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\InvitationLink;
use App\Domains\Access\Public\Data\InvitationLinkData;

/**
 * Query : l'état du lien d'un foyer du mariage du contexte (actif ou non, date de création), sans le jeton. Un foyer
 * inconnu ou d'un autre mariage n'a « pas de lien » (S5, aucun oracle).
 */
final readonly class ShowInvitationLink
{
    public function __invoke(string $householdId): InvitationLinkData
    {
        $link = InvitationLink::query()->where('household_id', $householdId)->whereNull('revoked_at')->first();

        return new InvitationLinkData($link !== null, $link?->created_at?->toIso8601String());
    }
}
