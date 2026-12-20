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

    /*
     * Textes de consentement (44b, C2), une entrée par finalité. `SyncConsentTexts` publie une nouvelle version quand le
     * texte d'ici diffère de la dernière publiée ; une version publiée n'est jamais modifiée. TEXTES PROVISOIRES : à
     * remplacer par les textes juridiques d'Alex (tâche 45, relecture des textes juridiques).
     */
    'consent_texts' => [
        'health_allergies' => '[Texte provisoire] J\'accepte que mes allergies et mon régime alimentaire soient enregistrés pour l\'organisation du mariage, et vus uniquement par les personnes qui s\'en occupent. Je peux les corriger ou les effacer à tout moment.',
        'health_on_behalf' => '[Texte provisoire] Je renseigne les allergies et les régimes des autres personnes de mon foyer avec leur accord. Chacune peut les corriger ou les effacer à tout moment.',
    ],

];
