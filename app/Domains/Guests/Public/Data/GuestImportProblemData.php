<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Une ligne du tableur qui n'a pas été importée : son numéro (celui du tableur, en-tête compris) et un code de raison.
 * Jamais la valeur de la cellule (S12) : ce sont des données de personnes.
 */
#[TypeScript]
final class GuestImportProblemData extends Data
{
    public function __construct(public int $row, public string $reason) {}
}
