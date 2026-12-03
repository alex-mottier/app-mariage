<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use InvalidArgumentException;

/**
 * URL signée refusée : durée absente ou supérieure à `WeddingFiles::MAX_URL_LIFETIME`, ou option non autorisée (S16).
 */
final class InvalidTemporaryUrl extends InvalidArgumentException
{
    public static function lifetime(int $seconds): self
    {
        return new self(sprintf('Invalid signed URL lifetime (%d s): it must be between 1 s and %d s.', $seconds, WeddingFiles::MAX_URL_LIFETIME));
    }

    public static function option(string $option): self
    {
        return new self(sprintf('Signed URL option [%s] is not allowed: only ResponseContentDisposition, as an attachment.', $option));
    }
}
