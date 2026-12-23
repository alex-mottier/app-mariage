<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Exceptions;

use RuntimeException;

/**
 * L'enregistrement des allergies est refusé (34b1, S12) : consentement absent, filler hors du foyer ou valeur trop longue.
 * Le message ne porte jamais la valeur.
 */
final class PersonHealthRefused extends RuntimeException
{
    public const int MAX_LENGTH = 2000;

    /** @param 'consent'|'on_behalf'|'household'|'too_long' $reason le motif, sans la valeur (34b2 : l'écran l'affiche sur le champ). */
    private function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }

    public static function consentMissing(): self
    {
        return new self('The consent for allergies must be explicitly given.', 'consent');
    }

    public static function onBehalfConsentMissing(): self
    {
        return new self('Entering the allergies of another person requires the explicit on-behalf consent.', 'on_behalf');
    }

    public static function notSameHousehold(): self
    {
        return new self('Allergies can be entered on behalf of a member of the same household only.', 'household');
    }

    public static function tooLong(): self
    {
        return new self('The allergies exceed '.self::MAX_LENGTH.' characters.', 'too_long');
    }
}
