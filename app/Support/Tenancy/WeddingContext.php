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
     * Le contexte de la requête (ou du job) **en cours**, résolu à chaque appel (tâche 70). Seule façon, dans `app/`,
     * d'obtenir le contexte hors d'une injection de méthode : aucune classe ne le reçoit par son constructeur ni ne le
     * garde en propriété (`tests/Arch/WeddingContextResolutionTest.php`). Un processus qui garde un objet d'une requête à
     * l'autre (contrôleur gardé sur sa route, serveur des tests navigateur) lirait sinon le contexte d'une requête passée.
     */
    public static function current(): self
    {
        return app(self::class);
    }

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

    /**
     * Prépare du travail qui s'exécutera **après la réponse** (`defer()`, `app()->terminating()`,
     * `dispatch()->afterResponse()`). À ce moment, les middlewares de route ont déjà vidé le contexte : sans cette
     * capture, le travail échoue avec `MissingWeddingContext` (fail-closed, jamais de perte silencieuse).
     *
     * Le mariage est capturé **maintenant** (sans contexte, l'appel échoue ici, pas plus tard) ; la closure rendue
     * l'applique avec `run()` sur le contexte de l'application courante au moment de l'exécution, puis rétablit
     * l'état précédent. Pour un travail long ou à réessayer : un job (`WeddingJob`), pas ceci.
     *
     * @template T
     *
     * @param  Closure(mixed...): T  $callback
     * @return Closure(mixed...): T
     */
    public function carry(Closure $callback): Closure
    {
        $wedding = $this->wedding();

        return static fn (mixed ...$arguments): mixed => self::current()->run($wedding, fn (): mixed => $callback(...$arguments));
    }
}
