<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;

/**
 * Quelles tables sont des tables de mariage : `weddings` et toute table qui porte une colonne `wedding_id`.
 *
 * Lié en `scoped` (AppServiceProvider), comme `WeddingContext` : Octane l'oublie à chaque requête, `queue:work` à chaque job.
 * Chaque table est lue une fois (une requête de métadonnées) pendant la requête ou le job, puis mémorisée. La mémoire ne
 * survit pas : une migration qui ajoute `wedding_id` à une table est vue dès la requête ou le job suivant, sans redémarrage
 * (relecture sécurité tâche 16, m7). Aucun état ne passe d'une requête à l'autre (S6).
 */
final class WeddingTables
{
    /** @var array<string, bool> */
    private array $known = [];

    public function isWeddingTable(ConnectionInterface $connection, string $table): bool
    {
        if ($table === 'weddings') {
            return true;
        }

        $key = ($connection instanceof Connection ? (string) $connection->getName() : 'unknown').'|'.$table;

        if (! isset($this->known[$key])) {
            // Une connexion qui ne sait pas lire son schéma est traitée comme une table de mariage (fail-closed).
            $this->known[$key] = ! $connection instanceof Connection || $connection->getSchemaBuilder()->hasColumn($table, 'wedding_id');
        }

        return $this->known[$key];
    }
}
