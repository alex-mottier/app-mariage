<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

/**
 * Jeton d'un lien d'invitation (S2) : 128 bits aléatoires (CSPRNG), écrits en base 64 sans remplissage et sûr pour une
 * URL (22 caractères). Seule l'empreinte SHA-256 (hexadécimale) sert à la recherche : un jeton à 128 bits d'entropie n'a
 * pas besoin d'un hachage lent, et l'empreinte est déterministe, donc indexable. Aucun état.
 */
final class InvitationToken
{
    public const int LENGTH = 22;

    public static function generate(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Vrai si la chaîne a la forme d'un jeton : évite toute requête pour une entrée manifestement étrangère. */
    public static function hasValidShape(string $token): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{'.self::LENGTH.'}\z/', $token) === 1;
    }
}
