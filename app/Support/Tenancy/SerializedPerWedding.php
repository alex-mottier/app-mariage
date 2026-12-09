<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Exécute un travail dans une transaction **sérialisée par mariage** (m60) : deux travaux du même mariage et de la même
 * ressource ne s'exécutent pas en même temps, deux mariages ne se gênent pas. Sert à un contrôle « lire un solde puis
 * écrire » (le plafond de personnes d'un mariage) : sans verrou, deux créations simultanées lisent le même solde et le
 * dépassent ensemble.
 *
 * Sur PostgreSQL, le verrou est un verrou consultatif de transaction (`pg_advisory_xact_lock`), pris avant le travail et
 * relâché au commit ou au rollback (jamais oublié, même après une exception). Il ne verrouille aucune ligne : une lecture
 * d'un autre mariage n'attend pas. Le nom du verrou vient du contexte (fail-closed : sans mariage, `MissingWeddingContext`),
 * jamais d'un argument. Sur SQLite (tests, une seule écriture à la fois), le verrou n'existe pas : seule la transaction reste.
 *
 * Comme `Atomically`, la connexion n'est jamais transmise au travail : le scope du mariage reste celui des modèles.
 */
final readonly class SerializedPerWedding
{
    /**
     * @template T
     *
     * @param  non-empty-string  $name  ressource protégée (`guests`)
     * @param  Closure(): T  $work
     * @return T
     */
    public function __invoke(string $name, Closure $work): mixed
    {
        $weddingId = app(WeddingContext::class)->id();

        return DB::transaction(static function () use ($weddingId, $name, $work): mixed {
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [self::resource($weddingId, $name)]);
            }

            return $work();
        });
    }

    /** Nom du verrou, haché par PostgreSQL en un entier de 64 bits. */
    public static function resource(string $weddingId, string $name): string
    {
        return "wedding:{$weddingId}:{$name}";
    }
}
