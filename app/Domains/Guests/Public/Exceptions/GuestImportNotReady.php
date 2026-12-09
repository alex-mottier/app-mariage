<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Exceptions;

use RuntimeException;

/**
 * L'import n'est pas dans l'état attendu (déjà lancé, terminé ou abandonné) ou la correspondance des colonnes ne convient pas
 * au fichier : rien n'a été écrit.
 */
final class GuestImportNotReady extends RuntimeException
{
    private function __construct(string $message, public readonly bool $mappingProblem = false)
    {
        parent::__construct($message);
    }

    public static function notStaged(): self
    {
        return new self('The import was already started or is finished.');
    }

    public static function invalidMapping(): self
    {
        return new self('The column mapping does not fit the file.', true);
    }
}
