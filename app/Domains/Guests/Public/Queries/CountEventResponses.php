<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\Attendance;
use Illuminate\Support\Str;

/**
 * Query : le nombre de réponses enregistrées pour un événement du mariage du contexte (tâche 32a, m85). Le contrôleur qui supprime un
 * événement s'en sert pour journaliser `event.deleted` dès que des invités ont répondu (`Core` ne peut pas appeler `Guests` ni
 * `Compliance`). Les réponses des personnes supprimées (foyer supprimé compris) ne comptent pas (m134). Un identifiant mal formé ou inconnu : 0.
 */
final readonly class CountEventResponses
{
    public function __invoke(string $eventId): int
    {
        $eventId = strtolower($eventId);

        return Str::isUuid($eventId) ? Attendance::query()->where('event_id', $eventId)->whereIn('person_id', Person::query()->select('id'))->count() : 0;
    }
}
