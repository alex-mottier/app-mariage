<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** L'équipe du mariage du contexte : la liste des membres (voir `TeamMemberData`). */
#[TypeScript]
final class TeamData extends Data
{
    /**
     * @param  list<TeamMemberData>  $members
     */
    public function __construct(
        public array $members,
    ) {}
}
