<?php

declare(strict_types=1);

namespace App\Support\Crypto;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Cast des colonnes de santé (allergies, régimes ; S12, S13) : chiffrées par `HealthEncrypter` (clé `HEALTH_KEY`), jamais
 * par `encrypted` de Laravel, qui utilise APP_KEY. Sans clé, lecture et écriture échouent (fail-closed).
 *
 * Valeur stockée : texte chiffré (colonne `text`). Aucune valeur en clair dans les journaux : les erreurs ne citent pas la valeur.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
final class HealthEncrypted implements CastsAttributes
{
    public function get(Model $model, string $key, #[\SensitiveParameter] mixed $value, #[\SensitiveParameter] array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return HealthEncrypter::fromConfig()->decrypt(is_string($value) ? $value : '');
    }

    public function set(Model $model, string $key, #[\SensitiveParameter] mixed $value, #[\SensitiveParameter] array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return HealthEncrypter::fromConfig()->encrypt($value);
    }
}
