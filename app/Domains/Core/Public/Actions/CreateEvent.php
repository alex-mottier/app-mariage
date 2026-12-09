<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Actions;

use App\Domains\Core\Internal\Event;
use App\Domains\Core\Public\Data\EventInput;

/**
 * Action : crée un événement dans le mariage du contexte (S5 : `wedding_id` vient du contexte, jamais de la demande).
 * Renvoie son identifiant.
 */
final readonly class CreateEvent
{
    public function __invoke(EventInput $input): string
    {
        $event = new Event;
        $event->fill($input->toAttributes());
        $event->save();

        return $event->id;
    }
}
