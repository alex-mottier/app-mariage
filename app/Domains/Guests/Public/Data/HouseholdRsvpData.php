<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use App\Domains\Core\Public\Data\EventData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Ce que l'écran « Répondre » (tâche 32b) lit pour le foyer de la session. `deadline` : dernier jour pour répondre (`Y-m-d`), ou
 * `null` sans date limite. `open` : faux une fois la date passée (réponses figées, affichage seul). `events` : les événements
 * invités et ouverts aux réponses ; `people` : les personnes du foyer qui ont au moins un de ces événements, adultes d'abord.
 */
#[TypeScript]
final class HouseholdRsvpData extends Data
{
    /**
     * @param  list<EventData>  $events
     * @param  list<RsvpPersonData>  $people
     */
    public function __construct(public ?string $deadline, public bool $open, public array $events, public array $people) {}
}
