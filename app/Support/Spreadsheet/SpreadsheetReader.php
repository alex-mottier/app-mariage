<?php

declare(strict_types=1);

namespace App\Support\Spreadsheet;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use Stringable;
use Throwable;
use ZipArchive;

/**
 * Lit un tableur envoyé par un utilisateur (CSV ou XLSX) en lignes de textes, avec les défenses de S15. Un fichier piégé
 * est refusé (`UnreadableSpreadsheet`) **avant** d'être décompressé ou interprété :
 *
 * - taille du contenu bornée avant tout ; le format se déduit du contenu (signature zip), jamais du nom ni du type annoncé ;
 * - XLSX : l'archive est inspectée par son répertoire central (nombre d'entrées, taille décompressée totale, taux de
 *   compression par entrée : bombe zip) puis chaque partie est cherchée pour une déclaration `DOCTYPE`/`ENTITY` (XXE) sur toute sa
 *   longueur, lue en flux par morceaux et bornée par la taille déclarée (UTF-16 compris) ; PhpSpreadsheet refuse en plus les entités de son côté ;
 * - la lecture ne charge que les lignes et colonnes permises (filtre de lecture), sans évaluer de formule : une formule est
 *   lue comme son texte (`=…`), que l'appelant refuse ;
 * - les cellules sont nettoyées : caractères de contrôle retirés, retours à la ligne et tabulations aplatis, espaces rognés (une
 *   cellule ne commence plus par une tabulation ou un retour chariot).
 *
 * Aucun fichier n'est écrit ailleurs que dans le dossier temporaire du système, en mode 0600, supprimé dans tous les cas.
 * L'objet ne retient aucun état : il est sûr sous Octane.
 */
final readonly class SpreadsheetReader
{
    /** Au-delà de cette taille décompressée, une entrée est soumise au taux de compression maximal (les petites parties XML se compressent bien). */
    private const int RATIO_THRESHOLD_BYTES = 65_536;

    /** Taille des morceaux lus pour chercher une déclaration `DOCTYPE`/`ENTITY` dans chaque partie de l'archive. */
    private const int XML_SCAN_CHUNK_BYTES = 65_536;

    /** Fin du morceau précédent gardée en tête du suivant (UTF-16 compris) : une déclaration à cheval sur deux morceaux est vue. */
    private const int XML_SCAN_OVERLAP_BYTES = 32;

    public function __invoke(string $content, SpreadsheetLimits $limits): SpreadsheetData
    {
        if (strlen($content) > $limits->maxBytes) {
            throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::TOO_LARGE);
        }

        $format = SpreadsheetFormat::detect($content) ?? throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::UNSUPPORTED);

        $rows = $format === SpreadsheetFormat::Xlsx ? $this->xlsxRows($content, $limits) : $this->csvRows($content, $limits);
        $rows = $this->trimmed($rows);

        if ($rows === []) {
            throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::EMPTY);
        }

        if (count($rows) > $limits->maxRows) {
            throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::TOO_MANY_ROWS);
        }

        if (max(array_map('count', $rows)) > $limits->maxColumns) {
            throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::TOO_MANY_COLUMNS);
        }

        return new SpreadsheetData($format, $rows);
    }

    /**
     * @return list<list<string>>
     */
    private function csvRows(string $content, SpreadsheetLimits $limits): array
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $stream = fopen('php://temp', 'r+b');

        if ($stream === false) {
            throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::UNREADABLE);
        }

        try {
            fwrite($stream, $content);
            rewind($stream);
            $separator = $this->separator($content);
            $this->refuseWideLine($content, $separator, $limits->maxColumns);
            $rows = [];

            while (($record = fgetcsv($stream, null, $separator, '"', '')) !== false) {
                // Lignes vides comprises : une ligne de trop suffit à refuser, sans lire (ni garder) le reste du fichier.
                if (count($rows) > $limits->maxRows) {
                    throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::TOO_MANY_ROWS);
                }

                if (count($record) > $limits->maxColumns) {
                    throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::TOO_MANY_COLUMNS);
                }

                $rows[] = array_map(fn (?string $cell): string => $this->clean($cell ?? ''), $record);
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    /**
     * `fgetcsv` construit tout l'enregistrement avant de le rendre : une ligne de 2 millions de séparateurs coûterait 144 Mo.
     * On compte donc les séparateurs hors guillemets, ligne par ligne, avant de lire (un enregistrement a au moins autant de
     * colonnes que de séparateurs hors guillemets, plus un).
     */
    private function refuseWideLine(string $content, string $separator, int $maxColumns): void
    {
        $unquoted = (string) preg_replace('/"(?:[^"]|"")*"/us', '', $content);

        if (preg_match('/^(?:[^\r\n'.preg_quote($separator, '/').']*'.preg_quote($separator, '/').'){'.$maxColumns.'}/m', $unquoted) === 1) {
            throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::TOO_MANY_COLUMNS);
        }
    }

    /** Séparateur le plus fréquent dans la première ligne non vide, hors guillemets : `;` (Excel français), tabulation (collage) ou `,`. */
    private function separator(string $content): string
    {
        $unquoted = (string) preg_replace('/"(?:[^"]|"")*"/us', '', $content);
        // Première ligne non vide, cherchée sans découper le contenu : 2 Mo de lignes vides donneraient deux millions d'éléments (A1).
        $first = preg_match('/^[^\r\n]*\S[^\r\n]*/mu', $unquoted, $match) === 1 ? $match[0] : '';

        $best = ',';
        $bestCount = substr_count($first, ',');

        foreach ([';', "\t"] as $candidate) {
            if (substr_count($first, $candidate) > $bestCount) {
                $best = $candidate;
                $bestCount = substr_count($first, $candidate);
            }
        }

        return $best;
    }

    /**
     * @return list<list<string>>
     */
    private function xlsxRows(string $content, SpreadsheetLimits $limits): array
    {
        $path = tempnam(sys_get_temp_dir(), 'import');

        if ($path === false) {
            throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::UNREADABLE);
        }

        try {
            file_put_contents($path, $content);
            $this->inspectArchive($path, $limits);

            return $this->loadFirstSheet($path, $limits);
        } finally {
            unlink($path);
        }
    }

    private function inspectArchive(string $path, SpreadsheetLimits $limits): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::UNREADABLE);
        }

        try {
            if ($zip->numFiles > $limits->zipMaxEntries) {
                throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::ARCHIVE_TOO_BIG);
            }

            $total = 0;

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $entry = $zip->statIndex($index);

                if ($entry === false) {
                    throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::UNREADABLE);
                }

                $total += $entry['size'];
                $compressed = max(1, $entry['comp_size']);

                if ($total > $limits->zipMaxUncompressedBytes
                    || ($entry['size'] > self::RATIO_THRESHOLD_BYTES && intdiv($entry['size'], $compressed) > $limits->zipMaxRatio)) {
                    throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::ARCHIVE_TOO_BIG);
                }

                if (str_contains($entry['name'], '..') || str_starts_with($entry['name'], '/') || str_contains($entry['name'], '\\')) {
                    throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::UNREADABLE);
                }
            }

            for ($index = 0; $index < $zip->numFiles; $index++) {
                if ($this->declaresEntities($zip, $index)) {
                    throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::UNSAFE_XML);
                }
            }
        } finally {
            $zip->close();
        }
    }

    private function declaresEntities(ZipArchive $zip, int $index): bool
    {
        $stream = $zip->getStreamIndex($index);

        if ($stream === false) {
            return false;
        }

        $carry = '';

        try {
            while (! feof($stream)) {
                $chunk = fread($stream, self::XML_SCAN_CHUNK_BYTES);

                if ($chunk === false || $chunk === '') {
                    break;
                }

                // Les NUL retirés, un XML en UTF-16 (BE ou LE) se lit comme de l'ASCII.
                $text = str_replace("\0", '', $carry.$chunk);

                if (preg_match('/<!(DOCTYPE|ENTITY)/i', $text) === 1) {
                    return true;
                }

                $carry = substr($carry.$chunk, -self::XML_SCAN_OVERLAP_BYTES);
            }
        } finally {
            fclose($stream);
        }

        return false;
    }

    /**
     * @return list<list<string>>
     */
    private function loadFirstSheet(string $path, SpreadsheetLimits $limits): array
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);
            // Une ligne et une colonne de plus que permis : de quoi voir le dépassement sans charger le reste.
            $reader->setReadFilter($this->filter($limits->maxRows + 1, $limits->maxColumns + 1));
            $names = $reader->listWorksheetNames($path);
            $reader->setLoadSheetsOnly($names[0] ?? null);
            $spreadsheet = $reader->load($path);
        } catch (Throwable $failure) {
            throw UnreadableSpreadsheet::because(
                stripos($failure->getMessage(), 'XXE') !== false || stripos($failure->getMessage(), 'entity') !== false
                    ? UnreadableSpreadsheet::UNSAFE_XML
                    : UnreadableSpreadsheet::UNREADABLE,
            );
        }

        try {
            $table = $spreadsheet->getActiveSheet()->toArray(null, false, false, false);
        } catch (Throwable) {
            throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::UNREADABLE);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return array_map(
            fn (array $row): array => array_map(fn (mixed $cell): string => $this->clean($this->text($cell)), array_values($row)),
            array_values($table),
        );
    }

    private function filter(int $maxRow, int $maxColumn): IReadFilter
    {
        return new class($maxRow, $maxColumn) implements IReadFilter
        {
            public function __construct(private readonly int $maxRow, private readonly int $maxColumn) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row <= $this->maxRow && Coordinate::columnIndexFromString($columnAddress) <= $this->maxColumn;
            }
        };
    }

    private function text(mixed $cell): string
    {
        return match (true) {
            $cell === null => '',
            is_bool($cell) => $cell ? 'TRUE' : 'FALSE',
            is_float($cell) => $cell === floor($cell) && abs($cell) < 1e15 ? sprintf('%.0f', $cell) : (string) $cell,
            is_scalar($cell) || $cell instanceof Stringable => (string) $cell,
            default => '',
        };
    }

    private function clean(string $cell): string
    {
        if (! mb_check_encoding($cell, 'UTF-8')) {
            $cell = mb_convert_encoding($cell, 'UTF-8', 'UTF-8');
        }

        $cell = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $cell);

        return trim((string) preg_replace('/\s+/u', ' ', $cell));
    }

    /**
     * Retire les cellules vides en fin de ligne et les lignes vides en fin de feuille.
     *
     * @param  list<list<string>>  $rows
     * @return list<list<string>>
     */
    private function trimmed(array $rows): array
    {
        $rows = array_map(function (array $row): array {
            while ($row !== [] && end($row) === '') {
                array_pop($row);
            }

            return $row;
        }, $rows);

        while ($rows !== [] && end($rows) === []) {
            array_pop($rows);
        }

        return $rows;
    }
}
