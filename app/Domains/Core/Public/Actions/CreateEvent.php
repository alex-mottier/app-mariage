<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Actions;

use App\Domains\Core\Internal\Event;
use App\Domains\Core\Public\Data\EventInput;
use App\Domains\Core\Public\Exceptions\EventLimitReached;
use App\Domains\Core\Public\Queries\CountRemainingEventSlots;
use App\Support\Tenancy\SerializedPerWedding;

/**
 * Action : crée un événement dans le mariage du contexte (S5 : `wedding_id` vient du contexte, jamais de la demande).
 * Refuse, sans rien écrire, si le plafond d'événements du mariage serait dépassé (m87) : le contrôle et l'écriture se font
 * dans la même transaction, sérialisée par mariage (verrou consultatif, comme le plafond d'invités, m60). Renvoie son identifiant.
 *
 * @throws EventLimitReached
 */
final readonly class CreateEvent
{
    public function __construct(private SerializedPerWedding $serialized, private CountRemainingEventSlots $remaining) {}

    public function __invoke(EventInput $input): string
    {
        return ($this->serialized)(CountRemainingEventSlots::LOCK, function () use ($input): string {
            if (($this->remaining)() < 1) {
                throw EventLimitReached::for(CountRemainingEventSlots::maxEvents());
            }

            $event = new Event;
            $event->fill($input->toAttributes());
            $event->save();

            return $event->id;
        });
    }
}
