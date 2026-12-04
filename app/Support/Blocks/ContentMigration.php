<?php

declare(strict_types=1);

namespace App\Support\Blocks;

use stdClass;

/**
 * Une étape de migration de contenu : monte un document de la version `fromVersion()` du schéma à `fromVersion() + 1`. Une rupture du
 * schéma (champ renommé, bloc scindé) s'accompagne de sa migration, jamais d'une réécriture des lignes à la main.
 * Les étapes sont enregistrées dans `BlocksServiceProvider`, l'ordre de la liste importe peu : `ContentMigrator` les chaîne.
 */
interface ContentMigration
{
    /** Version du schéma que cette étape sait lire ; elle produit la suivante. */
    public function fromVersion(): int;

    /** Document décodé en objets (`json_decode(..., false)`), rendu en objets. */
    public function migrate(stdClass $document): stdClass;
}
