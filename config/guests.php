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

    // Octroi et retrait de droits (limiteur `team-write`, m45) : requêtes par minute, par compte et par mariage.
    'team_write_rate_limit' => 20,

    // Journal des accès (m93, tâche 31b) : une « ouverture » (ou un « aperçu ») du même foyer n'écrit qu'une ligne par
    // fenêtre de ce nombre de minutes (0 = une ligne par visite). Une réponse envoyée est toujours notée.
    'access_log_window_minutes' => 30,

    // Date limite de réponse (tâche 32a) : le dernier jour est compris, jusqu'à 23 h 59 à l'heure de ce fuseau (mariages de la phase 1 : Suisse).
    'rsvp_timezone' => 'Europe/Zurich',

    // Import d'un tableur (tâche 25, S15) : taille du fichier (2 Mo), lignes (en-tête compris), colonnes ; XLSX = archive zip,
    // bornée avant lecture (entrées, taille décompressée totale, taux de compression par entrée) ; lignes de problèmes gardées.
    'import' => [
        'max_bytes' => 2_097_152,
        'max_rows' => 2001,
        'max_columns' => 30,
        'zip_max_entries' => 100,
        'zip_max_uncompressed_bytes' => 20_971_520,
        'zip_max_ratio' => 100,
        'preview_rows' => 5,
        'max_problems' => 50,
    ],

];
