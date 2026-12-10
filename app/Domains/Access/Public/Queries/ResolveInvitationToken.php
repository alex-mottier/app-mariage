<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\InvitationLinkIndex;
use App\Domains\Access\Internal\InvitationToken;
use App\Domains\Access\Public\Data\ResolvedInvitationToken;

/**
 * Query : empreinte du jeton, puis foyer, mariage et `revoked_at` (S2, S5). Utilisable sans contexte de mariage : c'est
 * le jeton qui désigne le mariage. Une entrée qui n'a pas la forme d'un jeton n'atteint pas la base ; une empreinte
 * inconnue donne `null`, comme un lien jamais émis (aucun oracle). Le lien d'un autre mariage n'est jamais confondu : seule
 * l'empreinte exacte désigne une ligne. La comparaison finale de l'empreinte est faite en temps constant (`hash_equals`).
 * Ne journalise rien, ne limite rien : limite de débit, session et journal des accès sont à la charge de l'appelant (31a, 28b, 28c).
 */
final readonly class ResolveInvitationToken
{
    public function __invoke(string $token): ?ResolvedInvitationToken
    {
        if (! InvitationToken::hasValidShape($token)) {
            return null;
        }

        $hash = InvitationToken::hash($token);
        $link = InvitationLinkIndex::query()->where('token_hash', $hash)->first();

        if ($link === null || ! hash_equals($link->token_hash, $hash)) {
            return null;
        }

        return new ResolvedInvitationToken($link->household_id, $link->wedding_id, $link->revoked_at, $link->id);
    }
}
