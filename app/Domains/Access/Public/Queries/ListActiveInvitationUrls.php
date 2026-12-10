<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\InvitationLink;
use App\Domains\Access\Public\Data\HouseholdInvitationUrl;
use App\Support\Hosts\GuestSiteUrl;
use App\Support\Tenancy\WeddingContext;

/**
 * Query : l'adresse du lien actif de chaque foyer du mariage du contexte, pour le PDF des QR (tâche 29). Les jetons sont
 * déchiffrés ici et nulle part ailleurs ; un foyer sans lien actif n'apparaît pas (aucun lien n'est créé en passant). Les
 * adresses ne doivent finir que dans le PDF privé : jamais dans une prop, un journal, un audit ou la file (S2, S16). Un
 * lien d'un autre mariage n'est pas vu (scope du contexte, S5). L'appelant autorise (`wedding.export`).
 */
final readonly class ListActiveInvitationUrls
{
    public function __construct(private WeddingContext $context) {}

    /**
     * @return list<HouseholdInvitationUrl>
     */
    public function __invoke(): array
    {
        $slug = $this->context->wedding()->slug;
        $urls = [];

        foreach (InvitationLink::query()->whereNull('revoked_at')->orderBy('created_at')->orderBy('id')->cursor() as $link) {
            $urls[] = new HouseholdInvitationUrl($link->household_id, GuestSiteUrl::for($slug, 'i/'.$link->token_encrypted));
        }

        return $urls;
    }
}
