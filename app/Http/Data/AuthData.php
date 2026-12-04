<?php

declare(strict_types=1);

namespace App\Http\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Prop partagée `auth` du back-office (S8) : l'utilisateur courant sous forme de DTO, ou null.
 */
#[TypeScript]
final class AuthData extends Data
{
    public function __construct(public ?UserData $user) {}
}
