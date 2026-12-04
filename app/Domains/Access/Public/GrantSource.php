<?php

declare(strict_types=1);

namespace App\Domains\Access\Public;

/**
 * Origine d'un grant : posé à la main par un membre habilité, ou à l'invitation d'un membre.
 */
enum GrantSource: string
{
    case Manual = 'manual';
    case Invitation = 'invitation';
}
