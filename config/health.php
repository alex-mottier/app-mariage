<?php

declare(strict_types=1);
use App\Domains\Guests\Public\PersonHealthColumn;

/*
 * Chiffrement des données de santé (allergies, régimes) : S12, S13, tâche 33.
 *
 * - `key` : clé dédiée, distincte d'APP_KEY (jamais la même, sinon une fuite ou une rotation d'APP_KEY touche la santé).
 *   Même format qu'APP_KEY (`base64:` + 32 octets). Génération : `echo "base64:$(openssl rand -base64 32)"`.
 *   Absente ou invalide : les conteneurs refusent de démarrer (`health:check` dans l'entrypoint) et toute lecture ou
 *   écriture échoue (fail-closed).
 * - `previous_keys` : anciennes clés (séparées par des virgules) encore acceptées en lecture pendant une rotation,
 *   le temps que `health:reencrypt` réécrive les données avec la clé courante.
 * - `sources` : classes `App\Support\Crypto\HealthColumn` à rechiffrer (déclarées par les domaines qui stockent de la santé).
 *
 * La clé vit dans l'environnement du serveur : hors image, hors dépôt, hors sauvegardes de base (S13).
 */
return [

    'key' => env('HEALTH_KEY'),

    'previous_keys' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('HEALTH_PREVIOUS_KEYS', ''))),
    )),

    'cipher' => 'AES-256-CBC',

    'sources' => [PersonHealthColumn::class],

];
