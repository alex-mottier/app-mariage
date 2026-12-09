<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\InvitationLink;
use App\Support\Hosts\GuestSiteUrl;
use App\Support\Tenancy\WeddingContext;

/**
 * Query : l'adresse complète du lien actif d'un foyer du mariage du contexte, pour « Copier le lien » (le jeton est
 * déchiffré ici, jamais stocké lisible). `null` sans lien actif, pour un foyer inconnu ou d'un autre mariage (S5).
 * L'adresse n'est jamais placée dans les props d'une page, un journal ou un événement d'audit (S2, S8) : elle ne sort que
 * dans la réponse d'une requête POST `no-store`. L'appelant autorise (`guests.edit`).
 */
final readonly class RevealInvitationLink
{
    public function __construct(private WeddingContext $context) {}

    public function __invoke(string $householdId): ?string
    {
        $link = InvitationLink::query()->where('household_id', $householdId)->whereNull('revoked_at')->first();

        return $link === null ? null : GuestSiteUrl::for($this->context->wedding()->slug, 'i/'.$link->token_encrypted);
    }
}
