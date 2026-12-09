<?php

declare(strict_types=1);

namespace App\Domains\Core\Public;

/**
 * Lien vers une carte OpenStreetMap pour un lieu (tâche 27a, conformité C) : une simple adresse de recherche, ouverte par un clic
 * de l'invité. Aucun appel à un service cartographique n'est fait par l'application ni par la page (pas de tuiles, pas
 * d'iframe, pas de géocodage). L'adresse est préférée au nom du lieu ; sans l'un ni l'autre, pas de lien.
 */
final readonly class OpenStreetMapLink
{
    public const string SEARCH_URL = 'https://www.openstreetmap.org/search?query=';

    public function __invoke(?string $venue, ?string $address): ?string
    {
        $place = trim((string) $address) !== '' ? trim((string) $address) : trim((string) $venue);

        return $place === '' ? null : self::SEARCH_URL.rawurlencode($place);
    }
}
