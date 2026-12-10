<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Une ligne de la grille : un groupe et son nombre de personnes (S8 : rien d'autre).
 */
#[TypeScript]
final class InvitedGroupRowData extends Data
{
    public function __construct(public string $id, public string $name, public int $peopleCount) {}
}
