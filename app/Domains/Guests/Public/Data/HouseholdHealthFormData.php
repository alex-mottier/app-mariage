<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Ce que l'écran des allergies (34c) lit : les deux textes de consentement en vigueur et la personne du foyer qui saisit
 * (`enteredById`, déduite côté serveur, m387) : pour toute autre personne, la case « avec leur accord » est exigée. Absent
 * (`null` dans `HouseholdRsvpData`) tant qu'un des textes n'est pas publié : l'écran n'offre alors pas la saisie. Jamais de valeur d'allergie.
 */
#[TypeScript]
final class HouseholdHealthFormData extends Data
{
    public function __construct(public HealthTextData $allergies, public HealthTextData $onBehalf, public ?string $enteredById) {}
}
