<?php

declare(strict_types=1);

/*
 * Durées de conservation (conformité C de CLAUDE.md). Source unique ; les purges planifiées (tâches ultérieures)
 * liront ces règles via App\Domains\Compliance\Public, jamais ce fichier directement.
 *
 * - days   : durée de conservation en jours à partir de l'ancre
 * - anchor : `wedding_date` (date du mariage) ou `created_at` (création de la donnée)
 */
return [

    'retention' => [
        'allergies' => ['days' => 30, 'anchor' => 'wedding_date'],
        'access_logs' => ['days' => 90, 'anchor' => 'created_at'],
        'exports' => ['days' => 2, 'anchor' => 'created_at'],
    ],

];
