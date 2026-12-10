<?php

declare(strict_types=1);

namespace App\Domains\Export\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Le dernier PDF des QR du mariage, pour l'écran des invités (S8 : DTO, jamais le fichier ni un lien). `households` compte
 * les foyers dans le PDF, `skipped` ceux qui n'ont pas de lien actif et n'y sont donc pas. `expiresAt` n'existe que pour un
 * PDF prêt ou expiré.
 */
#[TypeScript]
final class QrPdfData extends Data
{
    public function __construct(
        public string $id,
        public QrPdfStatus $status,
        public int $households,
        public int $skipped,
        public ?string $expiresAt,
    ) {}
}
