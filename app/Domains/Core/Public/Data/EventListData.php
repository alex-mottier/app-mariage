<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Les événements du mariage du contexte, dans l'ordre du jour (les heures non précisées à la fin).
 */
#[TypeScript]
final class EventListData extends Data
{
    /**
     * @param  list<EventData>  $events
     */
    public function __construct(public array $events) {}
}
