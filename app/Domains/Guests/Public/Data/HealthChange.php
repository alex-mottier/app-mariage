<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

/**
 * Une saisie d'allergies d'un foyer pour une personne (34b2) : la valeur (vide ou nulle = effacer), les cases cochées et
 * les versions de texte affichées. Elle ne porte ni `enteredBy` ni identifiant de foyer : `SubmitRsvp` les déduit du
 * foyer de la session (m387).
 */
final readonly class HealthChange
{
    public function __construct(
        public string $personId,
        public ?string $allergies,
        public bool $consent = false,
        public ?string $consentTextId = null,
        public bool $onBehalfConsent = false,
        public ?string $onBehalfTextId = null,
    ) {}
}
