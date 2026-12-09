<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Queries;

use App\Domains\Core\Internal\Event;
use App\Domains\Core\Public\Data\EventData;
use App\Domains\Core\Public\OpenStreetMapLink;

/**
 * Passe d'un événement à son DTO : la seule sortie des champs d'un événement (S8).
 */
final readonly class EventDataFactory
{
    public const string WALL_TIME = 'Y-m-d\TH:i';

    public function __construct(private OpenStreetMapLink $map) {}

    public function __invoke(Event $event): EventData
    {
        return new EventData(
            $event->id,
            $event->name,
            $event->venue,
            $event->address,
            $event->starts_at?->format(self::WALL_TIME),
            $event->ends_at?->format(self::WALL_TIME),
            $event->rsvp_enabled,
            ($this->map)($event->venue, $event->address),
        );
    }
}
