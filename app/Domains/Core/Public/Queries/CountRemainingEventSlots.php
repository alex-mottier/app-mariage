<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Queries;

use App\Domains\Core\Internal\Event;

/**
 * Query : combien d'événements le mariage du contexte peut encore créer (plafond `config('events.max_per_wedding')` moins
 * les événements non supprimés). Jamais négatif. Le contrôle suivi de l'écriture est sérialisé par mariage (`LOCK`, m87).
 */
final readonly class CountRemainingEventSlots
{
    /** Nom du verrou par mariage qui sérialise le contrôle du plafond puis l'écriture (`SerializedPerWedding`). */
    public const string LOCK = 'events';

    public function __invoke(): int
    {
        return max(0, self::maxEvents() - Event::query()->count());
    }

    public static function maxEvents(): int
    {
        $max = config('events.max_per_wedding');

        return is_int($max) ? $max : 30;
    }
}
