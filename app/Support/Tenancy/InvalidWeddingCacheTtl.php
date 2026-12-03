<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use InvalidArgumentException;

/**
 * Durée de cache refusée : le cache d'un mariage expire toujours (ni `null`, ni « pour toujours »), au plus
 * `WeddingCache::MAX_TTL` secondes.
 */
final class InvalidWeddingCacheTtl extends InvalidArgumentException
{
    public static function for(int $seconds): self
    {
        return new self(sprintf('Invalid wedding cache TTL (%d s): it must be between 1 and %d seconds.', $seconds, WeddingCache::MAX_TTL));
    }
}
