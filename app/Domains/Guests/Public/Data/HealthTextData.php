<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Une version publiée d'un texte de consentement santé : l'écran l'affiche et renvoie `id` avec la case cochée. */
#[TypeScript]
final class HealthTextData extends Data
{
    public function __construct(public string $id, public int $version, public string $body) {}
}
