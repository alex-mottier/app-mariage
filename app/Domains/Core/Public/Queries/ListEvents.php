<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Queries;

use App\Domains\Core\Internal\Event;
use App\Domains\Core\Public\Data\EventData;
use App\Domains\Core\Public\Data\EventListData;

/**
 * Query : les événements du mariage du contexte (S5 : fail-closed sans contexte, scope de `Event`), triés par heure de début,
 * ceux sans heure à la fin, puis par date de création. Renvoie un DTO, jamais un modèle (S8).
 */
final readonly class ListEvents
{
    public function __construct(private EventDataFactory $data) {}

    public function __invoke(): EventListData
    {
        $events = Event::query()->orderBy('created_at')->orderBy('id')->get()
            ->sortBy(fn (Event $event): string => $event->starts_at?->format('Y-m-d H:i') ?? '9999')
            ->values();

        return new EventListData(array_values($events->map(fn (Event $event): EventData => ($this->data)($event))->all()));
    }
}
