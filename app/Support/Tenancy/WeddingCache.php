<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Cache d'un mariage (S5, S6). Seule porte vers le cache pour les domaines (`Cache::` et `cache()` sont interdits
 * dans `app/Domains`, test d'architecture) : toute clé devient `w:{wedding_id}:{nom}`, l'id vient **du contexte**
 * et jamais d'un argument, et sans contexte chaque méthode lève `MissingWeddingContext` (fail-closed).
 *
 * Aucun état : le mariage est lu dans le contexte à chaque appel (`app()` désigne l'application de la requête sous
 * Octane), donc une instance gardée par erreur d'une requête à l'autre ne peut pas servir le mauvais mariage.
 *
 * Les données par mariage de longue durée (chiffrées, personnelles) ne vont pas dans le cache : il expire et se vide.
 */
final class WeddingCache
{
    public function key(string $name): string
    {
        if (preg_match('/\A[A-Za-z0-9._:-]+\z/', $name) !== 1) {
            throw InvalidWeddingKey::for($name);
        }

        return 'w:'.app(WeddingContext::class)->id().':'.$name;
    }

    public function get(string $name, mixed $default = null): mixed
    {
        return Cache::get($this->key($name), $default);
    }

    public function has(string $name): bool
    {
        return Cache::has($this->key($name));
    }

    public function put(string $name, mixed $value, DateTimeInterface|DateInterval|int|null $ttl = null): bool
    {
        return Cache::put($this->key($name), $value, $ttl);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function remember(string $name, DateTimeInterface|DateInterval|int|null $ttl, Closure $callback): mixed
    {
        return Cache::remember($this->key($name), $ttl, $callback);
    }

    public function forget(string $name): bool
    {
        return Cache::forget($this->key($name));
    }
}
