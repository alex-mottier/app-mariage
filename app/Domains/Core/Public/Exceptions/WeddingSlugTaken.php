<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Exceptions;

use RuntimeException;

/**
 * L'adresse du site demandée est déjà celle d'un autre mariage : rien n'a été écrit. Le slug est immuable, donc jamais repris.
 */
final class WeddingSlugTaken extends RuntimeException
{
    public static function for(string $slug): self
    {
        return new self("The wedding slug \"{$slug}\" is already taken.");
    }
}
