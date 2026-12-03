<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;

/**
 * Quelles tables sont des tables de mariage : `weddings` et toute table qui porte une colonne `wedding_id`.
 *
 * Lié en `singleton` (AppServiceProvider) : la réponse dépend du **schéma**, jamais de la requête ni du mariage, donc
 * elle peut vivre aussi longtemps que le processus (aucun état de requête, S6). Chaque table est lue une seule fois
 * (une requête de métadonnées), puis mémorisée : sans cela chaque jointure ou chaque écriture d'une requête en paierait
 * une. Sous Octane, le conteneur du worker est copié pour chaque requête : la mémoire reste celle du worker si le service
 * a déjà été résolu au démarrage, sinon elle vaut pour la requête (au pire une lecture par table et par requête). Une
 * migration qui ajoute `wedding_id` à une table s'applique au prochain démarrage de processus (déploiement).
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
