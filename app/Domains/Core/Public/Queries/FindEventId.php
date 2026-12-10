<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Queries;

use App\Domains\Core\Internal\Event;
use Illuminate\Support\Str;

/**
 * Query : l'identifiant, relu en base, d'un événement non supprimé du mariage du contexte (S5, fail-closed sans contexte).
 * Un identifiant inconnu, mal formé, supprimé ou d'un autre mariage ne trouve rien (`null`). La casse de l'identifiant fourni ne
 * compte pas (PostgreSQL compare les uuid sans la casse, SQLite non) : l'appelant utilise l'identifiant renvoyé, jamais
 * celui du client (m84).
 */
final readonly class FindEventId
{
    public function __invoke(string $eventId): ?string
    {
        $eventId = strtolower($eventId);

        if (! Str::isUuid($eventId)) {
            return null;
        }

        $id = Event::query()->whereKey($eventId)->value('id');

        return is_string($id) ? strtolower($id) : null;
    }
}
