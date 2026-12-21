<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Un foyer d'une proposition de fusion (57b) : son nom, le nombre de ses personnes et leurs noms (57c : déplacer une personne). */
#[TypeScript]
final class HouseholdSuggestionMemberData extends Data
{
    /**
     * @param  list<HouseholdSuggestionPersonData>  $members
     */
    public function __construct(public string $id, public string $name, public int $people, public array $members = []) {}
}
