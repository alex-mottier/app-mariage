<?php

declare(strict_types=1);

return [
    'limit_reached' => 'Ce mariage ne peut pas dépasser :max personnes.',
    'household_full' => 'Ce foyer ne peut pas dépasser :max personnes.',
    'plus_one_has_plus_one' => 'Cette personne a un +1 : retirez d’abord son +1 avant de lui retirer le droit de venir accompagnée.',
    'plus_one_is_plus_one' => 'Un +1 ne peut pas venir accompagné.',
    'plus_one_stays_with_guest' => 'Un +1 reste dans le foyer de la personne qui l’amène.',
    'plus_one_brings_plus_one' => 'Cette personne a un +1 : il faut retirer son +1 en même temps, ou le garder dans le foyer.',
    'merge_stale' => 'Ces foyers n’ont plus la même adresse : rechargez la liste, puis refaites la fusion.',
    'household_changed' => 'Ce foyer a changé depuis l’ouverture de la fiche (une personne a été ajoutée ou déplacée). Rien n’a été enregistré : rechargez la fiche, puis refaites vos modifications.',
    'household_linked_account' => 'Ce foyer contient une personne liée à un compte de l’équipe : il ne peut pas être supprimé.',
    'household_linked_account_removal' => 'Ce foyer contient une personne liée à un compte de l’équipe : elle ne peut pas en être retirée.',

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

    'group' => [
        'name_taken' => 'Un groupe porte déjà ce nom.',
        'limit_reached' => 'Ce mariage ne peut pas avoir plus de :max groupes.',
        'own_rights' => 'Vous ne pouvez pas vous ajouter à un groupe ni vous en retirer vous-même.',
        'not_held' => 'Ce groupe donne des droits que vous n’avez pas : vous ne pouvez pas y ajouter ni en retirer quelqu’un.',
        'not_allowed' => 'Vous n’avez pas le droit de faire cette modification : un groupe qui donne des droits demande la gestion de l’équipe.',
    ],
];
