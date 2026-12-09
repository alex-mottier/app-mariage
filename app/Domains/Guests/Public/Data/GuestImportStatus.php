<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Étapes d'un import d'invités (tâche 25) : fichier reçu et contrôlé (`Staged`), correspondance validée et job expédié
 * (`Queued`), en cours (`Processing`), terminé (`Done`) ou échoué sans rien écrire (`Failed`).
 */
#[TypeScript]
enum GuestImportStatus: string
{
    case Staged = 'staged';
    case Queued = 'queued';
    case Processing = 'processing';
    case Done = 'done';
    case Failed = 'failed';
}
