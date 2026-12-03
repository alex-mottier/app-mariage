<?php

declare(strict_types=1);

/*
 * Durées de conservation de securite.md (« Conservation »), avec les valeurs proposées, à valider par Alex.
 * Source unique ; les purges planifiées (tâche 46) liront ces règles via App\Domains\Compliance\Public, jamais
 * ce fichier directement.
 *
 * - interval : durée ISO 8601 (`P30D` jours, `PT48H` heures, `P12M` mois), du grain réel de la règle
 * - anchor   : valeur de App\Domains\Compliance\Public\Data\RetentionAnchor
 */
return [

    'retention' => [
        'allergies' => ['interval' => 'P30D', 'anchor' => 'wedding_date'],
        'guest_data' => ['interval' => 'P12M', 'anchor' => 'wedding_date'],
        'access_logs' => ['interval' => 'P90D', 'anchor' => 'created_at'],
        'exports' => ['interval' => 'PT48H', 'anchor' => 'created_at'],
        'deleted_people' => ['interval' => 'P30D', 'anchor' => 'deleted_at'],
    ],

];
