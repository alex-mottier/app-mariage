<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Lien d'accès refusé (S1, S11). Étend `AuthorizationException` (403 en HTTP). Deux règles : `unusable` (jeton inconnu,
 * expiré, déjà utilisé ou d'un autre mariage : un seul message, aucun oracle sur la cause) et `couple_only` (le préréglage
 * `Couple` ne s'émet que depuis la console de la plateforme).
 */
final class AccessLinkRefused extends AuthorizationException
{
    private string $rule = 'unusable';

    public static function unusable(): self
    {
        return self::because('unusable', 'This access link cannot be used.');
    }

    public static function coupleOnly(): self
    {
        return self::because('couple_only', 'Only the platform console can issue a link that grants the spouse preset.');
    }

    public function rule(): string
    {
        return $this->rule;
    }

    private static function because(string $rule, string $message): self
    {
        $refused = new self($message);
        $refused->rule = $rule;

        return $refused;
    }
}
