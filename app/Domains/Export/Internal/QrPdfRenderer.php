<?php

declare(strict_types=1);

namespace App\Domains\Export\Internal;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use FPDF;

/**
 * Met en page le PDF des QR (tâche 29) : une planche A4 de 3 colonnes sur 4 lignes de cartes à découper, chacune avec le QR
 * d'un foyer (dessiné en vectoriel, sans image ni police externe) et le nom du foyer en dessous. Pur calcul en mémoire : ne
 * lit ni n'écrit rien, ne parle à aucun réseau ; les adresses (jetons compris, S2) ne passent que par ici, vers le PDF
 * rendu en chaîne. Correction d'erreur `M` : lisible même sur un papier un peu abîmé.
 */
final class QrPdfRenderer
{
    public const float PAGE_WIDTH = 210.0;

    public const float PAGE_HEIGHT = 297.0;

    public const int COLUMNS = 3;

    public const int ROWS = 4;

    public const float MARGIN_X = 10.0;

    public const float MARGIN_Y = 8.5;

    /** Largeur et hauteur d'une carte, en mm. */
    public const float CELL_WIDTH = 63.3333;

    public const float CELL_HEIGHT = 70.0;

    /** Côté du QR en mm, hors zone de silence (le blanc de la carte en fait plus de 4 modules). */
    public const float QR_SIZE = 38.0;

    /** Haut du QR dans la carte, en mm. */
    public const float QR_TOP = 8.0;

    /**
     * @param  list<array{label: string, url: string}>  $cards
     */
    public function __invoke(array $cards, string $caption): string
    {
        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->SetCreator('app-mariage');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetLineWidth(0.1);

        foreach (array_chunk($cards, self::COLUMNS * self::ROWS) as $page) {
            $pdf->AddPage();

            foreach ($page as $index => $card) {
                $this->card($pdf, $card['label'], $card['url'], $caption, intdiv($index, self::COLUMNS), $index % self::COLUMNS);
            }
        }

        return $pdf->Output('S');
    }

    private function card(FPDF $pdf, string $label, string $url, string $caption, int $row, int $column): void
    {
        $left = self::MARGIN_X + $column * self::CELL_WIDTH;
        $top = self::MARGIN_Y + $row * self::CELL_HEIGHT;

        $pdf->SetDrawColor(190, 190, 190);
        $pdf->Rect($left, $top, self::CELL_WIDTH, self::CELL_HEIGHT);

        $this->qr($pdf, $url, $left + (self::CELL_WIDTH - self::QR_SIZE) / 2, $top + self::QR_TOP);

        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Helvetica', 'B', 11);
        $pdf->SetXY($left + 3, $top + self::QR_TOP + self::QR_SIZE + 4);
        $pdf->Cell(self::CELL_WIDTH - 6, 5, $this->latin1($label, 38), 0, 2, 'C');
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->SetTextColor(90, 90, 90);
        $pdf->Cell(self::CELL_WIDTH - 6, 4, $this->latin1($caption, 50), 0, 0, 'C');
    }

    /** Un rectangle noir par suite horizontale de modules sombres. */
    private function qr(FPDF $pdf, string $url, float $x, float $y): void
    {
        $matrix = Encoder::encode($url, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $size = $matrix->getWidth();
        $module = self::QR_SIZE / $size;

        $pdf->SetFillColor(0, 0, 0);

        for ($row = 0; $row < $size; $row++) {
            $run = 0;

            for ($column = 0; $column <= $size; $column++) {
                $dark = $column < $size && $matrix->get($column, $row) === 1;

                if ($dark) {
                    $run++;

                    continue;
                }

                if ($run > 0) {
                    $pdf->Rect($x + ($column - $run) * $module, $y + $row * $module, $run * $module, $module, 'F');
                    $run = 0;
                }
            }
        }
    }

    /** Les polices de base du PDF lisent du Windows-1252 : un caractère hors de cette table devient un point d'interrogation. */
    private function latin1(string $text, int $maxLength): string
    {
        $text = mb_strimwidth($text, 0, $maxLength, '…', 'UTF-8');
        $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);

        return $converted === false ? '?' : $converted;
    }
}
