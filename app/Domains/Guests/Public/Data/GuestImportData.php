<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Un import d'invités du mariage du contexte (S5, S8 : DTO, liste blanche). `headers` et `preview` (au plus 5 lignes) n'existent
 * qu'avant le traitement et sont vides ensuite ; `mapping` est la correspondance proposée (ou choisie). `rowCount` compte les
 * lignes non vides du tableur, en-tête compris.
 */
#[TypeScript]
final class GuestImportData extends Data
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $preview
     * @param  list<GuestImportProblemData>  $problems
     */
    public function __construct(
        public string $id,
        public GuestImportStatus $status,
        public int $rowCount,
        public bool $hasHeader,
        public array $headers,
        public array $preview,
        public ColumnMapping $mapping,
        public int $householdsCreated,
        public int $peopleCreated,
        public int $rowsSkipped,
        public array $problems,
        public ?string $failureReason,
    ) {}
}
