<?php

declare(strict_types=1);

namespace Tests\Support\Spreadsheet;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use ZipArchive;

/**
 * Fichiers de test du tableur : XLSX réel (écrit par PhpSpreadsheet) et fichiers piégés (bombe zip, XXE) fabriqués à la main.
 */
final class Fixtures
{
    /**
     * @param  list<list<string|int|float>>  $rows
     * @param  array<string, string>  $formulas  coordonnée => formule (`=1+1`), écrite comme formule
     */
    public static function xlsx(array $rows, array $formulas = []): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        foreach ($rows as $y => $row) {
            foreach (array_values($row) as $x => $value) {
                $sheet->setCellValueExplicit([$x + 1, $y + 1], $value, is_string($value) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
            }
        }

        foreach ($formulas as $coordinate => $formula) {
            $sheet->setCellValueExplicit($coordinate, $formula, DataType::TYPE_FORMULA);
        }

        return self::write(new Xlsx($spreadsheet));
    }

    /** Un XLSX valide dont une partie XML est remplacée (`$part` => nouveau contenu). */
    public static function xlsxWithPart(string $xlsx, string $part, string $content): string
    {
        return self::rewrite($xlsx, function (ZipArchive $zip) use ($part, $content): void {
            $zip->addFromString($part, $content);
        });
    }

    /** Un XLSX valide auquel on ajoute une entrée de `$bytes` octets nuls : se compresse à presque rien (bombe zip). */
    public static function xlsxWithPadding(string $xlsx, int $bytes): string
    {
        // Fichier creux sur disque : la fabrique ne tient jamais `$bytes` octets en mémoire.
        $padding = self::temp();
        $handle = fopen($padding, 'wb');
        ftruncate($handle, $bytes);
        fclose($handle);

        try {
            return self::rewrite($xlsx, function (ZipArchive $zip) use ($padding): void {
                $zip->addFile($padding, 'xl/padding.bin');
            });
        } finally {
            unlink($padding);
        }
    }

    /** Lit une partie d'un XLSX. */
    public static function part(string $xlsx, string $part): string
    {
        $path = self::temp();
        file_put_contents($path, $xlsx);
        $zip = new ZipArchive;
        $zip->open($path);
        $content = $zip->getFromName($part);
        $zip->close();
        unlink($path);

        return $content === false ? throw new RuntimeException("No part {$part}") : $content;
    }

    private static function rewrite(string $xlsx, callable $change): string
    {
        $path = self::temp();
        file_put_contents($path, $xlsx);
        $zip = new ZipArchive;
        $zip->open($path);
        $change($zip);
        $zip->close();
        $result = (string) file_get_contents($path);
        unlink($path);

        return $result;
    }

    private static function write(Xlsx $writer): string
    {
        $path = self::temp();
        $writer->save($path);
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    private static function temp(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fixture');

        return $path === false ? throw new RuntimeException('No temp file') : $path;
    }
}
