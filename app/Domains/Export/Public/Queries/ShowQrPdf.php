<?php

declare(strict_types=1);

namespace App\Domains\Export\Public\Queries;

use App\Domains\Export\Internal\QrPdfExport;
use App\Domains\Export\Public\Data\QrPdfData;

/**
 * Query : le dernier PDF des QR du mariage du contexte (S5), ou `null` s'il n'y en a jamais eu. Un PDF prêt dont l'heure est
 * passée est `expired`. Aucun lien ni fichier : l'état seulement (S8).
 */
final readonly class ShowQrPdf
{
    public function __invoke(): ?QrPdfData
    {
        $export = QrPdfExport::query()->latest('created_at')->latest('id')->first();

        if (! $export instanceof QrPdfExport) {
            return null;
        }

        return new QrPdfData($export->id, $export->visibleStatus(), $export->households, $export->skipped, $export->expires_at?->toIso8601String());
    }
}
