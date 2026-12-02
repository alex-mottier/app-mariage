<?php

declare(strict_types=1);

namespace App\Http\Data;

use App\Models\User;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Minimal example DTO for Inertia props (S8: props are DTOs, never models). Its TypeScript
 * type is generated into resources/js/generated/generated.d.ts by `composer types`.
 */
#[TypeScript]
final class UserData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public bool $emailVerified,
    ) {}

    public static function fromModel(User $user): self
    {
        return new self(
            id: $user->id,
            name: $user->name,
            email: $user->email,
            emailVerified: $user->email_verified_at !== null,
        );
    }
}
