<?php

declare(strict_types=1);

namespace App\Support\Spreadsheet;

/**
 * Formats de tableur lus : CSV (texte, virgule, point-virgule ou tabulation) et XLSX. Le format se déduit du contenu, jamais
 * du nom ni du type MIME annoncé par le client.
 */
enum SpreadsheetFormat: string
{
    case Csv = 'csv';
    case Xlsx = 'xlsx';

    /** Signature d'une archive zip (tout XLSX en est une). */
    private const string ZIP_SIGNATURE = "PK\x03\x04";

    public static function detect(string $content): ?self
    {
        if (str_starts_with($content, self::ZIP_SIGNATURE)) {
            return self::Xlsx;
        }

        // Du texte seulement : un octet nul trahit un binaire (xls, pdf, image…), que l'on ne lit pas comme du CSV.
        return str_contains($content, "\0") ? null : self::Csv;
    }
}
