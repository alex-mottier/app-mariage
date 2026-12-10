<?php

declare(strict_types=1);

namespace App\Domains\Export\Public;

use App\Domains\Export\Internal\QrPdfExport;
use Illuminate\Database\Eloquent\Model;

/**
 * Alias de morphs des modèles d'Export (sujets d'événements d'audit) : le fournisseur d'application les assemble sans
 * référencer un `Internal`. Renvoie des noms de classes, jamais d'instance.
 */
final class ExportMorphMap
{
    /**
     * @return array<string, class-string<Model>>
     */
    public static function aliases(): array
    {
        return ['qr_pdf_export' => QrPdfExport::class];
    }
}
