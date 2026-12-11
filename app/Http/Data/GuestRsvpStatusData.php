<?php

declare(strict_types=1);

namespace App\Http\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * État du bouton « Répondre » de l'accueil du site du mariage (32b, S8) : deux booléens.
 */
#[TypeScript]
final class GuestRsvpStatusData extends Data
{
    public function __construct(
        public bool $open,
        public bool $answered,
    ) {}
}
