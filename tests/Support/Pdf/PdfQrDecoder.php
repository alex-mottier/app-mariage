<?php

declare(strict_types=1);

namespace Tests\Support\Pdf;

use App\Domains\Export\Internal\QrPdfRenderer;
use RuntimeException;
use Zxing\QrReader;

/**
 * Relit un PDF des QR comme le ferait un téléphone, sans bibliothèque de PDF : les flux de contenu sont décompressés, les
 * rectangles pleins (`x y w h re f`) de chaque carte sont dessinés dans une image avec une zone de silence, puis décodés par
 * `khanamiryan/qrcode-detector-decoder` (dépendance de développement). Rend le texte de chaque QR, dans l'ordre des cartes
 * (page, ligne, colonne ; `null` si un QR n'est pas lisible).
 */
final class PdfQrDecoder
{
    private const int PIXELS_PER_MM = 12;

    private const float QUIET_MM = 8.0;

    /**
     * @return list<string|null>
     */
    public static function decode(string $pdf): array
    {
        $texts = [];

        foreach (self::contentStreams($pdf) as $stream) {
            $cells = [];

            foreach (self::rectangles($stream) as $rectangle) {
                $column = (int) floor(($rectangle[0] - QrPdfRenderer::MARGIN_X) / QrPdfRenderer::CELL_WIDTH);
                $row = (int) floor(($rectangle[1] - QrPdfRenderer::MARGIN_Y) / QrPdfRenderer::CELL_HEIGHT);
                $cells[$row * QrPdfRenderer::COLUMNS + $column][] = $rectangle;
            }

            ksort($cells);

            foreach ($cells as $index => $rectangles) {
                $texts[] = self::read($rectangles, $index % QrPdfRenderer::COLUMNS, intdiv($index, QrPdfRenderer::COLUMNS));
            }
        }

        return $texts;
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
            $rectangles[] = [(float) $match[1] / $k, QrPdfRenderer::PAGE_HEIGHT - ((float) $match[2] / $k) - $height, $width, $height];
        }

        return $rectangles;
    }

    /**
     * @param  list<array{float, float, float, float}>  $rectangles
     */
    private static function read(array $rectangles, int $column, int $row): ?string
    {
        $left = QrPdfRenderer::MARGIN_X + $column * QrPdfRenderer::CELL_WIDTH + (QrPdfRenderer::CELL_WIDTH - QrPdfRenderer::QR_SIZE) / 2;
        $top = QrPdfRenderer::MARGIN_Y + $row * QrPdfRenderer::CELL_HEIGHT + QrPdfRenderer::QR_TOP;
        $side = (int) round((QrPdfRenderer::QR_SIZE + 2 * self::QUIET_MM) * self::PIXELS_PER_MM);

        $image = imagecreatetruecolor($side, $side);
        $black = (int) imagecolorallocate($image, 0, 0, 0);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));

        foreach ($rectangles as [$x, $y, $width, $height]) {
            $x1 = (int) round(($x - $left + self::QUIET_MM) * self::PIXELS_PER_MM);
            $y1 = (int) round(($y - $top + self::QUIET_MM) * self::PIXELS_PER_MM);
            $x2 = (int) round(($x - $left + $width + self::QUIET_MM) * self::PIXELS_PER_MM) - 1;
            $y2 = (int) round(($y - $top + $height + self::QUIET_MM) * self::PIXELS_PER_MM) - 1;
            imagefilledrectangle($image, $x1, $y1, $x2, $y2, $black);
        }

        ob_start();
        imagepng($image);
        $png = ob_get_clean();

        if (! is_string($png)) {
            throw new RuntimeException('Could not encode the QR image.');
        }

        $text = (new QrReader($png, QrReader::SOURCE_TYPE_BLOB))->text();

        return is_string($text) && $text !== '' ? $text : null;
    }
}
