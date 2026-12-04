<?php

declare(strict_types=1);

namespace App\Support\Blocks;

use stdClass;

/**
 * Forme du document de site côté PHP : où sont les colonnes d'un conteneur (section, sous-section) et combien sont
 * utilisées. Les noms et les répartitions sont ceux de `resources/js/blocks/layout-tokens.ts` ; le schéma généré refuse
 * toute autre valeur, ce fichier ne fait que les lire.
 */
final class SiteLayout
{
    /** @var list<string> */
    public const COLUMN_KEYS = ['column1', 'column2', 'column3', 'column4'];

    /** Section -> colonne -> sous-section -> colonne -> blocs : 3 niveaux de conteneurs au plus (ADR 005), 2 de conteneurs. */
    public const MAX_CONTAINER_DEPTH = 2;

    public static function isContainer(stdClass $props): bool
    {
        return property_exists($props, 'column1');
    }

    /** Nombre de colonnes d'une répartition (`1-2` : 2) ; 0 si la valeur n'est pas une répartition. */
    public static function usedColumns(stdClass $props): int
    {
        $layout = $props->layout ?? null;

        return is_string($layout) && preg_match('/^[1-2](-[1-2]){0,3}$/', $layout) === 1 ? substr_count($layout, '-') + 1 : 0;
    }
}
