<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Support\Spreadsheet\SpreadsheetLimits;

/**
 * Limites de l'import (`config('guests.import')`, tâche 25, S15), lues à chaque appel : aucun état gardé (Octane).
 */
final readonly class GuestImportSettings
{
    public function limits(): SpreadsheetLimits
    {
        return new SpreadsheetLimits(
            maxBytes: $this->integer('max_bytes'),
            maxRows: $this->integer('max_rows'),
            maxColumns: $this->integer('max_columns'),
            zipMaxEntries: $this->integer('zip_max_entries'),
            zipMaxUncompressedBytes: $this->integer('zip_max_uncompressed_bytes'),
            zipMaxRatio: $this->integer('zip_max_ratio'),
        );
    }

    public function previewRows(): int
    {
        return $this->integer('preview_rows');
    }

    public function maxProblems(): int
    {
        return $this->integer('max_problems');
    }

    private function integer(string $key): int
    {
        return config()->integer("guests.import.{$key}");
    }
}
