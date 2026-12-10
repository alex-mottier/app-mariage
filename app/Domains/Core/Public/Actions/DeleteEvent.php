<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Actions;

use App\Domains\Core\Internal\Event;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : supprime (suppression douce, restaurable par l'équipe) un événement du mariage du contexte. Un identifiant inconnu ou d'un autre
 * mariage lève `ModelNotFoundException` (404, S5).
 *
 * @throws ModelNotFoundException
 */
final readonly class DeleteEvent
{
    public function __invoke(string $eventId): void
    {
        Event::query()->findOrFail(strtolower($eventId))->delete();
    }
}
