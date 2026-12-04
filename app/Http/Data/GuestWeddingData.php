<?php

declare(strict_types=1);

namespace App\Http\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Ce que le site invité sait du mariage de son sous-domaine (S8) : le slug, déjà public (c'est l'URL).
 */
#[TypeScript]
final class GuestWeddingData extends Data
{
    public function __construct(public string $slug) {}
}
