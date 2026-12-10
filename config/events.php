<?php

declare(strict_types=1);

/*
 * Limites du module Événements (m87 de la relecture sécurité de la tâche 27a) : sans plafond, des envois groupés répétés
 * créent des centaines d'événements par minute. Lu par `App\Domains\Core\Public\Queries\CountRemainingEventSlots`.
 */
return [

    // Événements (hors supprimés) par mariage : une journée de mariage en compte une dizaine.
    'max_per_wedding' => 30,

];
