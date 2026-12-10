<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use App\Domains\Core\Public\Data\EventData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * La section « Événements » du panneau d'un foyer (tâche 27c ; S8 : événements du mariage, identifiants, jamais un modèle).
 * `events` : tous les événements du mariage dans l'ordre du jour (une exception peut inviter à un événement que le groupe
 * ne reçoit pas) ; `eventIdsByPerson` : ceux auxquels chaque personne du foyer est invitée, tous motifs confondus (groupes et
 * exceptions, règle de `InvitedEvents`) ; `exceptions` : les exceptions posées sur les personnes du foyer.
 */
#[TypeScript]
final class HouseholdEventsData extends Data
{
    /**
     * @param  list<EventData>  $events
     * @param  array<string, list<string>>  $eventIdsByPerson
     * @param  list<PersonEventExceptionData>  $exceptions
     */
    public function __construct(public array $events, public array $eventIdsByPerson, public array $exceptions) {}
}
