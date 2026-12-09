<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Actions;

use App\Domains\Core\Internal\Event;
use App\Domains\Core\Public\Data\EventInput;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : remplace les champs d'un événement du mariage du contexte. Un identifiant inconnu ou d'un autre mariage lève
 * `ModelNotFoundException` (404, S5) : aucun oracle d'existence.
 *
 * @throws ModelNotFoundException
 */
final readonly class UpdateEvent
{
    public function __invoke(string $eventId, EventInput $input): void
    {
        $event = Event::query()->findOrFail($eventId);
        $event->fill($input->toAttributes());
        $event->save();
    }
}
