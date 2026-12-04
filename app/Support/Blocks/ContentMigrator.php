<?php

declare(strict_types=1);

namespace App\Support\Blocks;

use LogicException;
use stdClass;

/**
 * Remet un document stocké à la version courante du schéma en chaînant les migrations `N -> N+1`. Refuse (jamais de saut
 * silencieux) un document plus récent que le code, une version invalide ou une étape manquante. Aucun état de requête.
 */
final readonly class ContentMigrator
{
    /** @var array<int, ContentMigration> */
    private array $byVersion;

    /** @param  iterable<ContentMigration>  $migrations */
    public function __construct(public int $current, iterable $migrations = [])
    {
        $byVersion = [];

        foreach ($migrations as $migration) {
            $from = $migration->fromVersion();

            if (isset($byVersion[$from])) {
                throw new LogicException("Two content migrations start from version {$from}.");
            }

            $byVersion[$from] = $migration;
        }

        $this->byVersion = $byVersion;
    }

    /** @throws UnsupportedSchemaVersion */
    public function upgrade(stdClass $document, int $storedVersion): stdClass
    {
        if ($storedVersion < 1) {
            throw new UnsupportedSchemaVersion("Invalid stored schema version {$storedVersion}.");
        }

        if ($storedVersion > $this->current) {
            throw new UnsupportedSchemaVersion("Document is in schema version {$storedVersion}, newer than the supported {$this->current}.");
        }

        for ($version = $storedVersion; $version < $this->current; $version++) {
            $migration = $this->byVersion[$version]
                ?? throw new UnsupportedSchemaVersion("No content migration from version {$version}.");

            $document = $migration->migrate($document);
        }

        return $document;
    }
}
