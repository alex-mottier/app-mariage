<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\InvitationLink;
use App\Domains\Core\Internal\Household;

/**
 * Query : ce lien d'invitation est-il encore valable pour ce foyer, dans le mariage du contexte ? Relue à chaque requête
 * d'un foyer connecté (S3) : lien révoqué ou remplacé, foyer supprimé ou lien d'un autre mariage (le scope du contexte ne
 * le voit pas) donnent `false`, sans rien distinguer. Ne lit jamais le jeton.
 */
final readonly class IsInvitationLinkActive
{
    public function __invoke(string $linkId, string $householdId): bool
    {
        $link = InvitationLink::query()->whereKey($linkId)->where('household_id', $householdId)->first();

        if ($link === null || $link->revoked_at !== null) {
            return false;
        }

        return Household::query()->whereKey($householdId)->exists();
    }
}
