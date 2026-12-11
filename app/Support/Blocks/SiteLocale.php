<?php

declare(strict_types=1);

namespace App\Support\Blocks;

/**
 * Langues du site du mariage : l'unique liste côté PHP (liste fermée, `fr` obligatoire). Un test la compare au JSON Schema
 * généré depuis `LOCALES` (Zod) : une langue ajoutée d'un seul côté fait échouer la CI.
 */
enum SiteLocale: string
{
    case Fr = 'fr';
    case En = 'en';
    case De = 'de';
    case It = 'it';

    public const self DEFAULT = self::Fr;

    /** Langue de l'application si elle est prise en charge, sinon la langue par défaut (jamais une valeur de la requête). */
    public static function fromApp(string $locale): self
    {
        return self::tryFrom($locale) ?? self::DEFAULT;
    }
}
