<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\Group;
use Illuminate\Support\Str;

/**
 * Query : l'identifiant, relu en base, d'un groupe du mariage du contexte (S5, fail-closed sans contexte). Un identifiant
 * inconnu, mal formé ou d'un autre mariage ne trouve rien (`null`). La casse de l'identifiant fourni ne compte pas (PostgreSQL
 * compare les uuid sans la casse, SQLite non) : l'appelant utilise l'identifiant renvoyé, jamais celui du client (m84).
 */
final readonly class FindGroupId
{
    public function __invoke(string $groupId): ?string
    {
        $groupId = strtolower($groupId);

        if (! Str::isUuid($groupId)) {
            return null;
        }

        $id = Group::query()->whereKey($groupId)->value('id');

        return is_string($id) ? strtolower($id) : null;
    }
}
