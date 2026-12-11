<?php

declare(strict_types=1);

namespace App\Http\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Adresses relatives des actions de l'écran « Répondre » (32b, S8).
 */
#[TypeScript]
final class GuestRsvpRoutesData extends Data
{
    public function __construct(
        public string $submit,
        public string $companion,
        public string $forget,
        public string $home,
    ) {}
}
