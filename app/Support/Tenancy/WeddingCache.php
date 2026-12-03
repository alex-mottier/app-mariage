<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Carbon\CarbonInterval;
use Closure;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Cache d'un mariage (S5, S6). Seule porte vers le cache pour les domaines (`Cache::` et `cache()` sont interdits
 * dans `app/Domains`, test d'architecture) : toute clé devient `w:{wedding_id}:v{version}:{nom}`, l'id vient **du
 * contexte** et jamais d'un argument, et sans contexte chaque méthode lève `MissingWeddingContext` (fail-closed).
 *
 * - **Toujours une durée** : `put()` et `remember()` exigent un TTL de 1 s à `MAX_TTL` (7 jours) ; pas de `null`, pas de
 *   « pour toujours ». Le cache expire et se vide ; ce n'est pas un stockage (les données d'un mariage vivent en base).
 * - **Purge d'un mariage** : `flush()` incrémente le numéro de version du mariage, donc toutes ses clés changent d'un
 *   coup, avec un store qui ne sait pas supprimer par préfixe (`database`). Les anciennes entrées disparaissent à leur
 *   expiration, au plus `MAX_TTL` plus tard. À appeler à la suppression d'un mariage.
 *
 * Aucun état : le mariage est lu dans le contexte à chaque appel (`app()` désigne l'application de la requête sous
 * Octane), donc une instance gardée par erreur d'une requête à l'autre ne peut pas servir le mauvais mariage.
 */
final class WeddingCache
{
    /** Durée maximale d'une entrée, en secondes (7 jours). */
    public const int MAX_TTL = 604_800;

    public function key(string $name): string
    {
        if (preg_match('/\A[A-Za-z0-9._:-]+\z/', $name) !== 1) {
            throw InvalidWeddingKey::for($name);
        }

        return $this->prefix().$name;
    }

    public function get(string $name, mixed $default = null): mixed
    {
        return Cache::get($this->key($name), $default);
    }

    public function has(string $name): bool
    {
        return Cache::has($this->key($name));
    }

    public function put(string $name, mixed $value, DateTimeInterface|DateInterval|int $ttl): bool
    {
        return Cache::put($this->key($name), $value, self::seconds($ttl));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function remember(string $name, DateTimeInterface|DateInterval|int $ttl, Closure $callback): mixed
    {
        return Cache::remember($this->key($name), self::seconds($ttl), $callback);
    }

    public function forget(string $name): bool
    {
        return Cache::forget($this->key($name));
    }

    /**
     * Vide tout le cache du mariage courant (changement de version : les anciennes clés ne sont plus jamais relues).
     */
    public function flush(): void
    {
        $versionKey = $this->versionKey();

        Cache::add($versionKey, 1);
        Cache::increment($versionKey);
    }

    private function prefix(): string
    {
        // Le nom est validé par `key()` ; le préfixe ne dépend que du contexte.
        return 'w:'.app(WeddingContext::class)->id().':v'.$this->version().':';
    }

    private function versionKey(): string
    {
        return 'w:'.app(WeddingContext::class)->id().':version';
    }

    private function version(): int
    {
        $version = Cache::get($this->versionKey(), 1);

        // Redis renvoie le compteur en texte (« 2 ») après un INCRBY : on accepte un nombre écrit en chaîne.
        return is_numeric($version) && (int) $version > 0 ? (int) $version : 1;
    }

    private static function seconds(DateTimeInterface|DateInterval|int $ttl): int
    {
        $seconds = match (true) {
            is_int($ttl) => $ttl,
            $ttl instanceof DateInterval => (int) CarbonInterval::instance($ttl)->totalSeconds,
            default => Carbon::now()->diffInSeconds(Carbon::instance($ttl), false),
        };

        $seconds = (int) $seconds;

        if ($seconds < 1 || $seconds > self::MAX_TTL) {
            throw InvalidWeddingCacheTtl::for($seconds);
        }

        return $seconds;
    }
}
