<?php

declare(strict_types=1);

namespace App\Support\Spreadsheet;

use RuntimeException;

/**
 * Le tableur est refusé. `reason` est un code stable (traduit par l'appelant), le message ne contient jamais le contenu
 * du fichier (S12 : ce sont des données de personnes).
 */
final class UnreadableSpreadsheet extends RuntimeException
{
    public const string EMPTY = 'empty';

    public const string TOO_LARGE = 'too_large';

    public const string UNSUPPORTED = 'unsupported';

    public const string ARCHIVE_TOO_BIG = 'archive_too_big';

    public const string UNSAFE_XML = 'unsafe_xml';

    public const string TOO_MANY_ROWS = 'too_many_rows';

    public const string TOO_MANY_COLUMNS = 'too_many_columns';

    public const string UNREADABLE = 'unreadable';

    private function __construct(public readonly string $reason)
    {
        parent::__construct("The spreadsheet was refused: {$reason}.");
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
