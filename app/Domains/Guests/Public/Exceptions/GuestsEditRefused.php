<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * L'acteur n'a pas `guests.edit` : une Action d'écriture des invités le revérifie elle-même (défense en profondeur, m166 et
 * m167). Distinct de `GrantRefused` (refus d'un groupe ou d'un droit, S9) pour que l'appelant sache l'origine du refus :
 * 403 ici, erreur de champ pour un groupe. Étend `AuthorizationException` (403 en HTTP).
 */
final class GuestsEditRefused extends AuthorizationException
{
    public static function notAllowed(): self
    {
        return new self('You are not allowed to edit guests.');
    }
}
