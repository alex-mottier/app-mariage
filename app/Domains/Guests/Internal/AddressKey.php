<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use Illuminate\Support\Str;

/**
 * Forme normalisée d'une adresse postale (57b) : sans casse, sans accents, sans ponctuation, espaces réduits. Deux foyers
 * dont les clés sont égales et non nulles partagent la même adresse. Une adresse vide, ou sans lettre ni chiffre, n'a pas
 * de clé : elle ne regroupe jamais rien.
 */
final class AddressKey
{
    public static function of(?string $address): ?string
    {
        if ($address === null) {
            return null;
        }

        $ascii = Str::lower(Str::ascii($address));
        $key = trim((string) preg_replace('/[^a-z0-9]+/', ' ', $ascii));

        return $key === '' ? null : $key;
    }
}
