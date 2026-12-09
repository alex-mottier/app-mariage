<?php

declare(strict_types=1);

/*
 * Limites du module Invités (m58 de la relecture sécurité de la tâche 24a) : la liste n'est pas paginée et chaque
 * requête lit toutes les personnes du mariage, donc le nombre de personnes est borné par mariage. Lu par
 * `App\Domains\Guests\Public\Queries\CountRemainingGuestSlots` (création d'un foyer ici, import de la tâche 25).
 */
return [

    // Personnes (hors supprimées) par mariage.
    'max_people' => 2000,

    // Personnes d'un même foyer.
    'max_household_members' => 20,

    // Groupes par mariage (la liste des filtres les charge tous).
    'max_groups' => 50,

    // Écritures du module Invités (foyers, groupes) : requêtes par minute, par compte et par mariage (m62, S9 : chaque
    // refus de droits écrit une ligne d'audit, m45).
    'write_rate_limit' => 60,

];
