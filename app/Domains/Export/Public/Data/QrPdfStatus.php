<?php

declare(strict_types=1);

namespace App\Domains\Export\Public\Data;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * États d'un PDF des QR. `Queued`, `Processing`, `Ready` et `Failed` sont écrits par le job ; `Expired` n'est jamais stocké :
 * c'est un PDF prêt dont `expires_at` est passé (fichier supprimé, S16).
 */
#[TypeScript]
enum QrPdfStatus: string
{
    case Queued = 'queued';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
    case Expired = 'expired';
}
