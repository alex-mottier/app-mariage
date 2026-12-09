<?php

declare(strict_types=1);

namespace App\Support\Spreadsheet;

/**
 * Contenu lu d'un tableur : des lignes de textes nettoyés (sans caractère de contrôle, espaces rognés), la première feuille
 * pour un XLSX. Une ligne vide est conservée (les numéros de ligne restent ceux du tableur).
 */
final readonly class SpreadsheetData
{
    /**
     * @param  list<list<string>>  $rows
     */
    public function __construct(public SpreadsheetFormat $format, public array $rows) {}

    public function columnCount(): int
    {
        return $this->rows === [] ? 0 : max(array_map('count', $this->rows));
    }
}
