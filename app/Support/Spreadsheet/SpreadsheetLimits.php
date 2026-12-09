<?php

declare(strict_types=1);

namespace App\Support\Spreadsheet;

/**
 * Bornes de lecture d'un tableur reçu d'un utilisateur (S15). La taille du fichier, le nombre de lignes et de colonnes et,
 * pour un XLSX (archive zip), le nombre d'entrées, la taille décompressée totale et le taux de compression sont limités
 * **avant** toute lecture du contenu : un fichier piégé est refusé sans avoir été décompressé.
 */
final readonly class SpreadsheetLimits
{
    public function __construct(
        public int $maxBytes = 2_097_152,
        public int $maxRows = 2000,
        public int $maxColumns = 30,
        public int $zipMaxEntries = 100,
        public int $zipMaxUncompressedBytes = 20_971_520,
        public int $zipMaxRatio = 100,
    ) {}
}
