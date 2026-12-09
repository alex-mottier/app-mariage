<?php

declare(strict_types=1);

use App\Support\Spreadsheet\SpreadsheetFormat;
use App\Support\Spreadsheet\SpreadsheetLimits;
use App\Support\Spreadsheet\SpreadsheetReader;
use App\Support\Spreadsheet\UnreadableSpreadsheet;
use Tests\Support\Spreadsheet\Fixtures;

/*
 * Tâche 25 (S15) : lecture d'un tableur reçu d'un utilisateur. Formats CSV et XLSX, bornes de taille, de lignes et de
 * colonnes, fichiers piégés (bombe zip, XXE) refusés avant d'être lus.
 */

function readSheet(string $content, ?SpreadsheetLimits $limits = null): array
{
    return app(SpreadsheetReader::class)($content, $limits ?? new SpreadsheetLimits)->rows;
}

function refusalOf(string $content, ?SpreadsheetLimits $limits = null): string
{
    try {
        readSheet($content, $limits);
    } catch (UnreadableSpreadsheet $refused) {
        return $refused->reason;
    }

    return 'accepted';
}

describe('csv', function (): void {
    it('reads comma, semicolon and tab separated text', function (string $separator): void {
        $text = implode("\n", [
            implode($separator, ['Prénom', 'Nom']),
            implode($separator, ['Marie', 'Martin']),
        ]);

        expect(readSheet($text))->toBe([['Prénom', 'Nom'], ['Marie', 'Martin']]);
    })->with([',', ';', "\t"]);

    it('handles a byte order mark, quoted cells with separators and CRLF line ends', function (): void {
        $text = "\xEF\xBB\xBF\"Nom\";\"Foyer\"\r\n\"Martin, Marie\";\"Les \"\"Martin\"\"\"\r\n";

        expect(readSheet($text))->toBe([['Nom', 'Foyer'], ['Martin, Marie', 'Les "Martin"']]);
    });

    it('converts a Windows-1252 file to UTF-8', function (): void {
        $text = mb_convert_encoding("Prénom;Nom\nZoé;Müller", 'Windows-1252', 'UTF-8');

        expect(readSheet($text))->toBe([['Prénom', 'Nom'], ['Zoé', 'Müller']]);
    });

    it('trims cells, flattens line breaks and drops control characters', function (): void {
        $text = "\"  Marie \n Martin \";\"a\x07b\"";

        expect(readSheet($text))->toBe([['Marie Martin', 'ab']]);
    });

    it('rejects an empty file', function (): void {
        expect(refusalOf(''))->toBe(UnreadableSpreadsheet::EMPTY)
            ->and(refusalOf("\n\n"))->toBe(UnreadableSpreadsheet::EMPTY);
    });

    it('rejects a binary file that is not a spreadsheet', function (): void {
        expect(refusalOf("%PDF-1.7\0\0binary"))->toBe(UnreadableSpreadsheet::UNSUPPORTED);
    });
});

describe('csv bombs (A1)', function (): void {
    it('refuses a 2 MB file of empty lines as too many rows, without exhausting memory', function (): void {
        memory_reset_peak_usage();
        $before = memory_get_peak_usage();

        expect(refusalOf(str_repeat("a\n", 1_000_000)))->toBe(UnreadableSpreadsheet::TOO_MANY_ROWS)
            ->and(refusalOf(str_repeat("\n", 2_000_000)))->toBe(UnreadableSpreadsheet::TOO_MANY_ROWS)
            ->and(memory_get_peak_usage() - $before)->toBeLessThan(64 * 1024 * 1024);
    });

    it('refuses a row wider than the column limit as soon as it is read', function (): void {
        $wide = "a;b\n".str_repeat(';', 40)."\n";

        expect(refusalOf($wide))->toBe(UnreadableSpreadsheet::TOO_MANY_COLUMNS)
            ->and(refusalOf(str_repeat(',', 2_000_000)))->toBe(UnreadableSpreadsheet::TOO_MANY_COLUMNS);
    });

    it('applies the same limits to pasted text of that size', function (): void {
        expect(refusalOf(str_repeat("\t\n", 5000)))->toBe(UnreadableSpreadsheet::TOO_MANY_ROWS);
    });
});

describe('xlsx', function (): void {
    it('reads the first sheet as text, numbers included', function (): void {
        $xlsx = Fixtures::xlsx([['Prénom', 'Téléphone'], ['Marie', 41791234567]]);

        expect(readSheet($xlsx))->toBe([['Prénom', 'Téléphone'], ['Marie', '41791234567']]);
    });

    it('does not evaluate a formula: it reads its text, which the caller then refuses', function (): void {
        $xlsx = Fixtures::xlsx([['Prénom'], ['Marie']], ['A3' => '=HYPERLINK("http://evil.test","x")']);

        expect(readSheet($xlsx)[2][0])->toStartWith('=');
    });
});

describe('limits', function (): void {
    it('rejects a file over the size limit before reading it', function (): void {
        expect(refusalOf("a;b\n1;2", new SpreadsheetLimits(maxBytes: 3)))->toBe(UnreadableSpreadsheet::TOO_LARGE);
    });

    it('rejects too many rows, in csv and in xlsx', function (): void {
        $rows = array_map(fn (int $i): array => ["Invité {$i}", 'x'], range(1, 11));
        $csv = implode("\n", array_map(fn (array $row): string => implode(';', $row), $rows));

        expect(refusalOf($csv, new SpreadsheetLimits(maxRows: 10)))->toBe(UnreadableSpreadsheet::TOO_MANY_ROWS)
            ->and(refusalOf(Fixtures::xlsx($rows), new SpreadsheetLimits(maxRows: 10)))->toBe(UnreadableSpreadsheet::TOO_MANY_ROWS)
            ->and(refusalOf($csv, new SpreadsheetLimits(maxRows: 11)))->toBe('accepted');
    });

    it('rejects too many columns, in csv and in xlsx', function (): void {
        $row = ['a', 'b', 'c', 'd'];

        expect(refusalOf(implode(';', $row), new SpreadsheetLimits(maxColumns: 3)))->toBe(UnreadableSpreadsheet::TOO_MANY_COLUMNS)
            ->and(refusalOf(Fixtures::xlsx([$row]), new SpreadsheetLimits(maxColumns: 3)))->toBe(UnreadableSpreadsheet::TOO_MANY_COLUMNS);
    });
});

describe('booby-trapped files', function (): void {
    it('rejects a zip bomb without inflating it', function (): void {
        $bomb = Fixtures::xlsxWithPadding(Fixtures::xlsx([['Prénom'], ['Marie']]), 40 * 1024 * 1024);

        // Le fichier tient dans la limite de taille : c'est sa taille décompressée qui est refusée.
        expect(strlen($bomb))->toBeLessThan(2 * 1024 * 1024)
            ->and(refusalOf($bomb))->toBe(UnreadableSpreadsheet::ARCHIVE_TOO_BIG);
    });

    it('rejects an entry whose compression ratio is absurd even under the total limit', function (): void {
        $bomb = Fixtures::xlsxWithPadding(Fixtures::xlsx([['Prénom']]), 5 * 1024 * 1024);

        expect(refusalOf($bomb))->toBe(UnreadableSpreadsheet::ARCHIVE_TOO_BIG);
    });

    it('rejects an archive with too many entries', function (): void {
        expect(refusalOf(Fixtures::xlsx([['Prénom']]), new SpreadsheetLimits(zipMaxEntries: 2)))->toBe(UnreadableSpreadsheet::ARCHIVE_TOO_BIG);
    });

    it('rejects an XLSX with an external entity (XXE) in any XML part, and never reads the target', function (string $part): void {
        $valid = Fixtures::xlsx([['Prénom'], ['Marie']]);
        $xml = Fixtures::part($valid, $part);
        $trapped = preg_replace(
            '/(<\?xml[^>]*\?>)/',
            "\$1\n<!DOCTYPE x [<!ENTITY xxe SYSTEM \"file:///etc/passwd\">]>",
            $xml,
            1,
        );
        $file = Fixtures::xlsxWithPart($valid, $part, (string) $trapped);

        expect(refusalOf($file))->toBe(UnreadableSpreadsheet::UNSAFE_XML);
    })->with(['xl/workbook.xml', 'xl/worksheets/sheet1.xml', 'xl/sharedStrings.xml', '[Content_Types].xml']);

    it('rejects a UTF-16 encoded DOCTYPE', function (): void {
        $valid = Fixtures::xlsx([['Prénom']]);
        $xml = '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE x [<!ENTITY y "z">]><worksheet/>';
        $trapped = Fixtures::xlsxWithPart($valid, 'xl/worksheets/sheet1.xml', mb_convert_encoding($xml, 'UTF-16LE', 'UTF-8'));

        expect(refusalOf($trapped))->toBe(UnreadableSpreadsheet::UNSAFE_XML);
    });

    it('finds a DOCTYPE declared after the first 8 KB of any part', function (string $part): void {
        $valid = Fixtures::xlsx([['Prénom'], ['Marie']]);
        $xml = Fixtures::part($valid, $part);
        $trapped = (string) preg_replace('/(<\?xml[^>]*\?>)/', '$1<!-- '.str_repeat('x', 20_000).' --><!DOCTYPE x [<!ENTITY y "z">]>', $xml, 1);

        expect(refusalOf(Fixtures::xlsxWithPart($valid, $part, $trapped)))->toBe(UnreadableSpreadsheet::UNSAFE_XML);
    })->with(['xl/worksheets/sheet1.xml', '[Content_Types].xml']);

    it('rejects a corrupted archive cleanly', function (): void {
        expect(refusalOf("PK\x03\x04garbage that is not a zip"))->toBe(UnreadableSpreadsheet::UNREADABLE);
    });

    it('rejects an archive that is a zip but not a spreadsheet', function (): void {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('readme.txt', 'hello');
        $zip->close();
        $content = (string) file_get_contents($path);
        unlink($path);

        expect(refusalOf($content))->toBe(UnreadableSpreadsheet::UNREADABLE);
    });
});

it('detects the format from the content, not from a name', function (): void {
    expect(SpreadsheetFormat::detect("PK\x03\x04..."))->toBe(SpreadsheetFormat::Xlsx)
        ->and(SpreadsheetFormat::detect("a;b\n"))->toBe(SpreadsheetFormat::Csv)
        ->and(SpreadsheetFormat::detect("\0\0"))->toBeNull();
});
