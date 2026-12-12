<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use App\Domains\Core\Public\Data\EventData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Les réponses à un événement (tâche 35a, S8) : l'événement, les compteurs et une ligne par personne invitée, par foyer puis
 * prénom. Seules les personnes invitées et non supprimées comptent (m134) ; un +1 compte comme les autres.
 */
#[TypeScript]
final class EventResponsesData extends Data
{
    /**
     * @param  list<EventResponseRowData>  $rows
     */
    public function __construct(
        public EventData $event,
        public int $yes,
        public int $no,
        public int $pending,
        public array $rows,
    ) {}
}
