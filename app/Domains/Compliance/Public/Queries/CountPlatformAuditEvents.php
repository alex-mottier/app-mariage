<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Queries;

use App\Domains\Compliance\Internal\PlatformAuditEvent;

/**
 * Query : nombre de lignes du journal de la plateforme (S11). Ne donne que le compte, jamais une ligne : sert à rendre
 * idempotent le semis de démonstration. Aucun parcours de `app.` ne l'appelle.
 */
final readonly class CountPlatformAuditEvents
{
    public function __invoke(): int
    {
        return PlatformAuditEvent::query()->count();
    }
}
