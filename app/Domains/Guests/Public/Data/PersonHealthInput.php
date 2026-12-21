<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

/**
 * Ce qu'une saisie d'allergies transmet à `RecordPersonHealth` (34b1) : la valeur (vide ou nulle = effacer), les cases
 * cochées et la version du texte que l'écran affichait. `$enteredBy` : la personne qui saisit, si ce n'est pas la personne
 * concernée (même foyer) ; elle donne alors aussi le consentement « pour le compte de ».
 */
final readonly class PersonHealthInput
{
    public function __construct(
        public ?string $allergies,
        public bool $consent = false,
        public ?string $consentTextId = null,
        public ?string $enteredBy = null,
        public bool $onBehalfConsent = false,
        public ?string $onBehalfTextId = null,
    ) {}
}
