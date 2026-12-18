<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Queries;

use App\Domains\Compliance\Internal\PlatformAuditEvent;
use App\Domains\Compliance\Public\PlatformAuditAction;

/**
 * Query : nombre de lignes du journal de la plateforme (S11). Ne donne que le compte, jamais une ligne : sert à rendre
 * idempotent le semis de démonstration (toutes les lignes, ou celles d'une seule action). Aucun parcours de `app.` ne l'appelle.
 */
final readonly class CountPlatformAuditEvents
{
    public function __invoke(?PlatformAuditAction $action = null): int
    {
        return $action instanceof PlatformAuditAction
            ? PlatformAuditEvent::query()->where('action', $action)->count()
            : PlatformAuditEvent::query()->count();
    }
}
