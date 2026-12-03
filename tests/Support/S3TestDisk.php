<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\SkippedWithMessageException;

/**
 * Garde-fous des tests qui écrivent sur le S3 local (ADR 006), les mêmes que `S3StorageTest` : stockage non configuré
 * ou injoignable = saut, sauf si `S3_REQUIRED=true` (échec) ; bucket qui ne finit pas par `-test` = **échec sans
 * rien écrire** (jamais le bucket de développement `app-mariage-local`).
 */
final class S3TestDisk
{
    /**
     * @return array<string, mixed> la configuration du disque `s3`, sûre à utiliser
     */
    public static function config(): array
    {
        $config = config('filesystems.disks.s3');
        $required = filter_var(env('S3_REQUIRED', false), FILTER_VALIDATE_BOOLEAN);
        $unavailable = static fn (string $reason) => $required
            ? Assert::fail("{$reason} (S3_REQUIRED=true: these tests must run, not be skipped).")
            : throw new SkippedWithMessageException($reason);

        foreach (['key', 'secret', 'bucket', 'endpoint'] as $option) {
            if (blank($config[$option] ?? null)) {
                $unavailable("S3 storage not configured (missing disk option [{$option}])");
            }
        }

        $endpoint = parse_url((string) $config['endpoint']);
        $port = $endpoint['port'] ?? (($endpoint['scheme'] ?? 'http') === 'https' ? 443 : 80);
        $socket = @fsockopen((string) ($endpoint['host'] ?? ''), (int) $port, $errorCode, $errorMessage, 1.0);

        if ($socket === false) {
            $unavailable("S3 storage unreachable at {$config['endpoint']} ({$errorMessage})");
        } else {
            fclose($socket);
        }

        if (! str_ends_with((string) $config['bucket'], '-test')) {
            Assert::fail("Refusing to run S3 tests against bucket [{$config['bucket']}]: its name must end with '-test' (use make test).");
        }

        return $config;
    }
}
