<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Lien d'accès refusé (S1, S11). Étend `AuthorizationException` (403 en HTTP). Trois règles : `unusable` (jeton inconnu,
 * expiré, déjà utilisé ou d'un autre mariage : un seul message, aucun oracle sur la cause) et `couple_only` (le préréglage
 * `Couple` ne s'émet que depuis la console de la plateforme) et `already_member` (le compte est déjà membre du mariage : le lien n'est pas consommé). À l'invitation d'un co-organisateur
 * (55c1) : `not_allowed` (sans `team.manage`), `not_held` (un droit que l'invitant n'a pas) et `person_unavailable` (la personne est déjà liée à un compte).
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

    public static function alreadyMember(): self
    {
        return self::because('already_member', 'This account is already a member of this wedding.');
    }

    public static function notAllowed(): self
    {
        return self::because('not_allowed', 'Managing the team requires the team.manage permission.');
    }

    public static function notHeld(): self
    {
        return self::because('not_held', 'A link cannot grant a right the inviter does not hold.');
    }

    public static function personUnavailable(): self
    {
        return self::because('person_unavailable', 'This person cannot be linked to a new account.');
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
