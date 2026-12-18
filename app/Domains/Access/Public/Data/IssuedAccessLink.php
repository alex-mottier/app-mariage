<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use DateTimeInterface;

/**
 * Lien d'accès qui vient d'être émis. `token` n'existe qu'ici, une seule fois : il n'est ni stocké, ni relisible, ni
 * journalisé (S1). L'appelant le montre à l'émetteur tout de suite, ou le perd.
 */
final readonly class IssuedAccessLink
{
    public function __construct(
        public string $id,
        public string $token,
        public DateTimeInterface $expiresAt,
    ) {}

    /** Ne jamais laisser le jeton partir dans un `var_dump`, une trace ou un log d'exception. */
    public function __debugInfo(): array
    {
        return ['id' => $this->id, 'token' => '***', 'expiresAt' => $this->expiresAt];
    }
}
