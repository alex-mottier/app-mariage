<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Data;

/**
 * Demande de création d'un mariage : l'adresse du site (slug), les prénoms du couple (un prénom chacun, jamais un nom
 * complet, m44), la date (`Y-m-d`) ou `null` tant qu'elle est « à définir », et les événements de base à créer (`null` = ceux
 * de `CreateWedding::BASE_EVENTS`, liste vide = aucun). Validée par `CreateWedding`, qui ne fait confiance à aucun appelant.
 */
final readonly class NewWeddingInput
{
    /**
     * @param  list<string>|null  $eventNames
     */
    public function __construct(
        public string $slug,
        public string $partnerOne,
        public string $partnerTwo,
        public ?string $weddingDate = null,
        public ?array $eventNames = null,
    ) {}
}
