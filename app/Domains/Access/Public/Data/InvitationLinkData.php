<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * État du lien d'invitation d'un foyer, pour le panneau du foyer (S8 : jamais le jeton ni son empreinte ; le lien se lit
 * à la demande par `RevealInvitationLink`, pas dans les props de la page).
 */
#[TypeScript]
final class InvitationLinkData extends Data
{
    public function __construct(
        public bool $active,
        public ?string $createdAt,
    ) {}
}
