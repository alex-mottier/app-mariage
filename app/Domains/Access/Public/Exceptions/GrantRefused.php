<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Octroi de droits refusé (S9) : on n'accorde que ce qu'on a, et jamais à soi-même. Étend `AuthorizationException`
 * (403 en HTTP). Le message ne dit que la règle, jamais l'identité de la cible. `rule` est le code de la règle
 * (`not_held`, `own_rights`, `not_allowed`, `last_couple`, `couple_only`), le même que dans le journal d'audit.
 */
final class GrantRefused extends AuthorizationException
{
    private string $rule = 'not_held';

    public static function notHeld(): self
    {
        return self::because('not_held', 'You can only grant permissions you hold yourself.');
    }

    public static function notAllowed(): self
    {
        return self::because('not_allowed', 'You are not allowed to manage permissions or group members.');
    }

    public static function ownRights(): self
    {
        return self::because('own_rights', 'You cannot change your own permissions.');
    }

    public static function lastCouple(): self
    {
        return self::because('last_couple', 'The permissions of the last spouse account cannot be changed.');
    }

    public static function coupleOnly(): self
    {
        return self::because('couple_only', 'Only a spouse can remove a spouse.');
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
