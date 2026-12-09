<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Octroi de droits refusé (S9) : on n'accorde que ce qu'on a, et jamais à soi-même. Étend `AuthorizationException`
 * (403 en HTTP). Le message ne dit que la règle, jamais l'identité de la cible.
 */
final class GrantRefused extends AuthorizationException
{
    public static function notHeld(): self
    {
        return new self('You can only grant permissions you hold yourself.');
    }

    public static function notAllowed(): self
    {
        return new self('You are not allowed to manage permissions or group members.');
    }

    public static function ownRights(): self
    {
        return new self('You cannot change your own permissions.');
    }
}
