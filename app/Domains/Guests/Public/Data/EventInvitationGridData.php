<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use App\Domains\Core\Public\Data\EventData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * La grille « qui est invité à quoi » (S8 : noms et identifiants seulement). `events` : colonnes, dans l'ordre du jour ;
 * `groups` : lignes, par nom ; `invited` : pour chaque groupe convié quelque part, les identifiants de ses événements.
 */
#[TypeScript]
final class EventInvitationGridData extends Data
{
    /**
     * @param  list<EventData>  $events
     * @param  list<InvitedGroupRowData>  $groups
     * @param  array<string, list<string>>  $invited  identifiant de groupe => identifiants d'événements
     */
    public function __construct(public array $events, public array $groups, public array $invited) {}
}
