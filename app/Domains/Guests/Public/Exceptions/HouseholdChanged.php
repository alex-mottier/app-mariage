<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Exceptions;

use RuntimeException;

/**
 * Le foyer a changé depuis l'ouverture du formulaire (m160) : une personne y a été rattachée ou en est partie. La
 * modification est refusée, rien n'a été écrit, pour ne pas supprimer sans trace une personne que l'écran n'a jamais montrée.
 */
final class HouseholdChanged extends RuntimeException
{
    public static function sinceOpened(): self
    {
        return new self('The household changed since the form was opened.');
    }
}
