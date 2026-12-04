<?php

declare(strict_types=1);

namespace App\Http\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * JETABLE (spike tâche 17) : le document de site voyage en TEXTE JSON, pas en tableau. Un tableau PHP écrase `{}` en `[]`
 * (`zones`), ce que le schéma refuse : le texte garde la forme exacte. Tâche 39 : décider avec le modèle de site.
 */
#[TypeScript]
final class SpikeEditorData extends Data
{
    public function __construct(
        public string $documentJson,
        public string $locale,
        public string $saveUrl,
    ) {}
}
