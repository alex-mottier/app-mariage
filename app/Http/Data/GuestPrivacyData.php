<?php

declare(strict_types=1);

namespace App\Http\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Page de confidentialité du site du mariage (44b) : les textes de consentement en vigueur et l'adresse du retour à l'accueil.
 */
#[TypeScript]
final class GuestPrivacyData extends Data
{
    /**
     * @param  list<GuestConsentTextData>  $consents
     */
    public function __construct(
        public array $consents,
        public string $home,
    ) {}
}
