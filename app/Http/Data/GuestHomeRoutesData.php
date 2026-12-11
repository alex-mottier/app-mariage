<?php

declare(strict_types=1);

namespace App\Http\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Adresses relatives des actions de l'accueil du site du mariage (32b, S8).
 */
#[TypeScript]
final class GuestHomeRoutesData extends Data
{
    public function __construct(
        public string $forget,
        public string $rsvp,
    ) {}
}
