<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Domains\Core\Internal\Wedding;
use Closure;

/**
 * Mariage courant de la requête (ou du job). Lié en `scoped` (AppServiceProvider) : le conteneur le recrée à chaque
 * requête sous Octane, donc rien ne survit d'une requête à l'autre (S6). Aucune propriété statique.
 *
 * Fail-closed (S5) : sans mariage, `wedding()` et `id()` lèvent `MissingWeddingContext`. Il n'existe aucun accesseur
 * qui rende « null » et que le scope pourrait interpréter comme « pas de filtre ».
 */
final class WeddingContext
{
    private ?Wedding $wedding = null;

    /**
     * Pose le mariage courant. Un second appel avec un autre mariage échoue : le contexte ne change pas en cours de
     * requête (utiliser `run()`, à réserver aux jobs, seeders et à la console admin auditée).
     */
    public function set(Wedding $wedding): void
    {
        if ($this->wedding !== null && $this->wedding->id !== $wedding->id) {
            throw WeddingContextMismatch::forContextChange($this->wedding->id, $wedding->id);
        }

        $this->wedding = $wedding;
    }

    public function clear(): void
    {
        $this->wedding = null;
    }

    public function has(): bool
    {
        return $this->wedding !== null;
    }

    public function wedding(): Wedding
    {
        return $this->wedding ?? throw MissingWeddingContext::create();
    }

    public function id(): string
    {
        return $this->wedding()->id;
    }

    /**
     * Exécute `$callback` dans le contexte d'un autre mariage, puis rétablit l'état précédent (même en cas d'échec).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(Wedding $wedding, Closure $callback): mixed
    {
        $previous = $this->wedding;
        $this->wedding = $wedding;

        try {
            return $callback();
        } finally {
            $this->wedding = $previous;
        }
    }
}
