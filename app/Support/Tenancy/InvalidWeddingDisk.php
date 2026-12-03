<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use RuntimeException;

/**
 * Le disque des fichiers des mariages n'est pas un S3 privé (ou, en test, pas un bucket `-test`) : on refuse de
 * l'ouvrir plutôt que d'écrire des fichiers d'invités au mauvais endroit (S14, S16).
 */
final class InvalidWeddingDisk extends RuntimeException
{
    public static function notPrivateS3(string $disk, string $reason): self
    {
        return new self(sprintf('Wedding files disk [%s] refused: %s. It must be a private S3 disk.', $disk, $reason));
    }

    public static function notTestBucket(string $bucket): self
    {
        return new self(sprintf('Wedding files bucket [%s] refused in the testing environment: its name must end with "-test".', $bucket));
    }
}
