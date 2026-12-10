<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use App\Domains\Core\Public\Data\EventData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Les événements auxquels un foyer est invité (S8 : événements du mariage, jamais un modèle). `events` : ceux auxquels au
 * moins une personne du foyer est conviée, dans l'ordre du jour ; `eventIdsByPerson` : pour chaque personne du foyer, les
 * identifiants des siens (une liste vide si aucun), dans le même ordre.
 */
#[TypeScript]
final class InvitedEventsData extends Data
{
    /**
     * @param  list<EventData>  $events
     * @param  array<string, list<string>>  $eventIdsByPerson
     */
    public function __construct(public array $events, public array $eventIdsByPerson) {}
}
