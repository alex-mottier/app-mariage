<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Exceptions;

use InvalidArgumentException;

/**
 * Slug de mariage refusé : il ne serait pas servi par la route des sites invités (ADR 003).
 */
final class InvalidWeddingSlug extends InvalidArgumentException
{
    public static function for(string $slug): self
    {
        return new self("Wedding slug \"{$slug}\" is not a valid guest site label (shape or reserved name).");
    }
}
