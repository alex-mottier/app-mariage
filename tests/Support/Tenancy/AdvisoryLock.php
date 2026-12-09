<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Support\Facades\DB;

/**
 * Observe, depuis une seconde connexion PostgreSQL, le verrou consultatif que `SerializedPerWedding` tient pour un mariage.
 */
final class AdvisoryLock
{
    /** Tente de prendre le verrou du mariage depuis une autre connexion : `false` s'il est déjà tenu. */
    public static function isFree(string $weddingId, string $name): bool
    {
        config(['database.connections.pgsql_probe' => config('database.connections.pgsql')]);
        DB::purge('pgsql_probe');

        $rows = DB::connection('pgsql_probe')->select(
            'select pg_try_advisory_xact_lock(hashtextextended(?, 0)) as free',
            [SerializedPerWedding::resource($weddingId, $name)],
        );

        return (bool) $rows[0]->free;
    }
}
