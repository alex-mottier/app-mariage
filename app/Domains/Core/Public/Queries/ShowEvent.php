<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Queries;

use App\Domains\Core\Internal\Event;
use App\Domains\Core\Public\Data\EventData;
use Illuminate\Support\Str;

/**
 * Query : un événement du mariage du contexte, pour son panneau. Un identifiant inconnu, mal formé ou d'un autre mariage
 * ne trouve rien (`null`), jamais une erreur qui trahirait son existence (S5).
 */
final readonly class ShowEvent
{
    public function __construct(private EventDataFactory $data) {}

    public function __invoke(string $eventId): ?EventData
    {
        $eventId = strtolower($eventId);

        if (! Str::isUuid($eventId)) {
            return null;
        }

        $event = Event::query()->find($eventId);

        return $event instanceof Event ? ($this->data)($event) : null;
    }
}
