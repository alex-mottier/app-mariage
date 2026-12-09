<?php

declare(strict_types=1);

return [
    'limit_reached' => 'Ce mariage ne peut pas dépasser :max personnes.',

    // Import d'un tableur (tâche 25) : raison du refus d'un fichier (codes de `UnreadableSpreadsheet`).
    'import' => [
        'invalid_mapping' => 'Choisissez une colonne différente pour chaque champ, dont au moins le prénom.',
        'refused' => [
            'empty' => 'Ce tableur ne contient aucune ligne.',
            'too_large' => 'Ce fichier est trop volumineux.',
            'unsupported' => 'Ce format n’est pas pris en charge : envoyez un fichier CSV ou XLSX.',
            'archive_too_big' => 'Ce fichier est refusé : son contenu décompressé est démesuré.',
            'unsafe_xml' => 'Ce fichier est refusé : il contient des instructions que nous ne lisons pas.',
            'too_many_rows' => 'Ce tableur contient trop de lignes.',
            'too_many_columns' => 'Ce tableur contient trop de colonnes.',
            'unreadable' => 'Ce fichier n’a pas pu être lu : est-ce bien un tableur CSV ou XLSX ?',
        ],
    ],
];
