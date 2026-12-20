<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Un lien d'accès non consommé et non révoqué, tel que l'écran « Équipe » le montre (S1, S8) : l'identifiant, le préréglage,
 * l'état (`pending` ou `expired`, lu par `AccountInvitation::state()`, m328) et les dates en ISO 8601. Jamais le jeton ni son
 * empreinte : le lien n'est affiché qu'une fois, à son émission.
 */
#[TypeScript]
final class PendingAccessLinkData extends Data
{
    public function __construct(
        public string $id,
        public string $preset,
        public string $state,
        public string $createdAt,
        public string $expiresAt,
    ) {}
}
