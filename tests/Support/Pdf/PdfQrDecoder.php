<?php

declare(strict_types=1);

namespace Tests\Support\Pdf;

use App\Domains\Export\Internal\QrPdfRenderer;
use RuntimeException;
use Zxing\QrReader;

/**
 * Relit un PDF des QR sans bibliothèque de PDF : les flux de contenu sont décompressés et les rectangles pleins
 * (`x y w h re f`) de chaque carte sont regroupés, dans l'ordre des cartes (page, ligne, colonne).
 *
 * - `moduleGrids()` rend les modules sombres posés dans le PDF : le test les compare à l'encodage de l'adresse attendue
 *   (déterministe, pour des adresses aléatoires).
 * - `decode()` dessine ces rectangles dans une image avec une zone de silence et la lit avec
 *   `khanamiryan/qrcode-detector-decoder` (dépendance de développement), comme le ferait un téléphone. Ce décodeur rate
 *   environ 1 QR parfait sur 80, même sur une image dessinée sans passer par le PDF : à n'utiliser qu'avec des adresses
 *   fixes déjà vérifiées.
 */
final class PdfQrDecoder
{
    /** Quelques résolutions : un texte décodé est toujours juste (le QR est contrôlé par sa somme), seul un échec se retente. */
    private const array RESOLUTIONS = [20, 12, 16, 24, 14, 18, 10];

    private const float QUIET_MM = 8.0;

    /**
     * Le texte de chaque QR (`null` si un QR n'est pas lisible).
     *
     * @return list<string|null>
     */
    public static function decode(string $pdf): array
    {
        return array_map(
            static fn (array $cell): ?string => self::read($cell['rectangles'], $cell['column'], $cell['row']),
            self::cells($pdf),
        );
    }

    /**
     * Les modules de chaque QR : une chaîne de `0` et `1` par ligne (`1` = module sombre).
     *
     * @return list<list<string>>
     */
    public static function moduleGrids(string $pdf): array
    {
        $grids = [];

        foreach (self::cells($pdf) as $cell) {
            $rectangles = $cell['rectangles'];
            $module = min(array_map(static fn (array $rectangle): float => $rectangle[3], $rectangles));
            $size = (int) round(QrPdfRenderer::QR_SIZE / $module);
            $left = min(array_map(static fn (array $rectangle): float => $rectangle[0], $rectangles));
            $top = min(array_map(static fn (array $rectangle): float => $rectangle[1], $rectangles));
            $rows = [];

            for ($y = 0; $y < $size; $y++) {
                $row = '';

                for ($x = 0; $x < $size; $x++) {
                    $centerX = $left + ($x + 0.5) * $module;
                    $centerY = $top + ($y + 0.5) * $module;
                    $dark = false;

                    foreach ($rectangles as [$rx, $ry, $rw, $rh]) {
                        if ($centerX >= $rx && $centerX <= $rx + $rw && $centerY >= $ry && $centerY <= $ry + $rh) {
                            $dark = true;

                            break;
                        }
                    }

                    $row .= $dark ? '1' : '0';
                }

                $rows[] = $row;
            }

            $grids[] = $rows;
        }

        return $grids;
    }

    /**
     * @return list<array{column: int, row: int, rectangles: list<array{float, float, float, float}>}>
     */
    private static function cells(string $pdf): array
    {
        $result = [];

        foreach (self::contentStreams($pdf) as $stream) {
            $cells = [];

            foreach (self::rectangles($stream) as $rectangle) {
                $column = (int) floor(($rectangle[0] - QrPdfRenderer::MARGIN_X) / QrPdfRenderer::CELL_WIDTH);
                $row = (int) floor(($rectangle[1] - QrPdfRenderer::MARGIN_Y) / QrPdfRenderer::CELL_HEIGHT);
                $cells[$row * QrPdfRenderer::COLUMNS + $column][] = $rectangle;
            }

            ksort($cells);

            foreach ($cells as $index => $rectangles) {
                $result[] = ['column' => $index % QrPdfRenderer::COLUMNS, 'row' => intdiv($index, QrPdfRenderer::COLUMNS), 'rectangles' => $rectangles];
            }
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private static function contentStreams(string $pdf): array
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches);
        $streams = [];

        foreach ($matches[1] as $raw) {
            $inflated = @gzuncompress($raw);

            if ($inflated !== false && str_contains($inflated, ' re f')) {
                $streams[] = $inflated;
            }
        }

        return $streams;
    }

    /**
     * @return list<array{float, float, float, float}> x, haut, largeur, hauteur en mm (haut de la page = 0)
     */
    private static function rectangles(string $stream): array
    {
        preg_match_all('/(-?[\d.]+) (-?[\d.]+) (-?[\d.]+) (-?[\d.]+) re f/', $stream, $matches, PREG_SET_ORDER);
        $k = 72 / 25.4;
        $rectangles = [];

        foreach ($matches as $match) {
            $width = (float) $match[3] / $k;
            $height = (float) $match[4] / $k;
            // FPDF écrit l'arête haute et une hauteur négative (le PDF compte depuis le bas de la page).
            $top = QrPdfRenderer::PAGE_HEIGHT - ((float) $match[2] / $k) - ($height > 0 ? $height : 0.0);
            $rectangles[] = [(float) $match[1] / $k, $top, $width, abs($height)];
        }

        return $rectangles;
    }

    /**
     * @param  list<array{float, float, float, float}>  $rectangles
     */
    private static function read(array $rectangles, int $column, int $row): ?string
    {
        foreach (self::RESOLUTIONS as $pixelsPerMm) {
            $text = self::readAt($rectangles, $column, $row, $pixelsPerMm);

            if ($text !== null) {
                return $text;
            }
        }

        return null;
    }

    /**
     * @param  list<array{float, float, float, float}>  $rectangles
     */
    private static function readAt(array $rectangles, int $column, int $row, int $pixelsPerMm): ?string
    {
        $left = QrPdfRenderer::MARGIN_X + $column * QrPdfRenderer::CELL_WIDTH + (QrPdfRenderer::CELL_WIDTH - QrPdfRenderer::QR_SIZE) / 2;
        $top = QrPdfRenderer::MARGIN_Y + $row * QrPdfRenderer::CELL_HEIGHT + QrPdfRenderer::QR_TOP;
        $side = (int) round((QrPdfRenderer::QR_SIZE + 2 * self::QUIET_MM) * $pixelsPerMm);

        $image = imagecreatetruecolor($side, $side);
        $black = (int) imagecolorallocate($image, 0, 0, 0);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));

        foreach ($rectangles as [$x, $y, $width, $height]) {
            $x1 = (int) round(($x - $left + self::QUIET_MM) * $pixelsPerMm);
            $y1 = (int) round(($y - $top + self::QUIET_MM) * $pixelsPerMm);
            $x2 = (int) round(($x - $left + $width + self::QUIET_MM) * $pixelsPerMm) - 1;
            $y2 = (int) round(($y - $top + $height + self::QUIET_MM) * $pixelsPerMm) - 1;
            imagefilledrectangle($image, $x1, $y1, $x2, $y2, $black);
        }

        ob_start();
        imagepng($image);
        $png = ob_get_clean();

        if (! is_string($png)) {
            throw new RuntimeException('Could not encode the QR image.');
        }

        // GD et non Imagick : le décodeur charge toute l'image en mémoire avec Imagick.
        $text = (new QrReader($png, QrReader::SOURCE_TYPE_BLOB, false))->text();

        return is_string($text) && $text !== '' ? $text : null;
    }
}
