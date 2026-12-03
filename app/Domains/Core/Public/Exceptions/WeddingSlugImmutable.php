<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Exceptions;

use LogicException;

/**
 * Le slug d'un mariage ne change pas après sa création (QR imprimés, liens envoyés).
 */
final class WeddingSlugImmutable extends LogicException
{
    public static function for(mixed $slug): self
    {
        return new self('The slug of wedding "'.(is_string($slug) ? $slug : get_debug_type($slug)).'" cannot be changed after creation.');
    }
}
