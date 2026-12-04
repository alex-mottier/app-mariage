<?php

declare(strict_types=1);

namespace App\Support\Blocks\Spike;

use App\Support\Blocks\DataProviderInterface;
use App\Support\Blocks\GuestViewer;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingContextMismatch;

/**
 * JETABLE : DataProvider `household_events` du bloc « Programme » sur des données fictives. Contrat à conserver en
 * tâche 38 : les événements DU FOYER seulement, du mariage du contexte ; sans foyer (anonyme), aucun événement.
 */
final readonly class SpikeHouseholdEventsProvider implements DataProviderInterface
{
    public function __construct(private WeddingContext $context) {}

    public function key(): string
    {
        return 'household_events';
    }

    public function provide(?GuestViewer $viewer, array $props): array
    {
        $empty = ['timezone' => 'Europe/Zurich', 'events' => []];

        if ($viewer === null) {
            return $empty;
        }

        if ($viewer->weddingId !== $this->context->id()) {
            throw WeddingContextMismatch::forContextChange($viewer->weddingId, $this->context->id());
        }

        $wedding = SpikeFixtures::all()[$this->context->wedding()->slug] ?? null;
        $invited = $wedding['households'][$viewer->householdId]['events'] ?? [];
        $events = [];

        foreach ($invited as $eventId) {
            $event = $wedding['events'][$eventId] ?? null;

            if ($event !== null) {
                $events[] = ['id' => $eventId, ...$event];
            }
        }

        return ['timezone' => 'Europe/Zurich', 'events' => $events];
    }
}
