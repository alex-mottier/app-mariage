<?php

declare(strict_types=1);

namespace App\Http\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Version en vigueur d'un texte de consentement, affichée sur la page de confidentialité du site du mariage (44b).
 */
#[TypeScript]
final class GuestConsentTextData extends Data
{
    public function __construct(
        public string $purpose,
        public int $version,
        public string $body,
        public string $publishedOn,
    ) {}
}
