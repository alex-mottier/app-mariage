<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use LogicException;

/**
 * Implémentation de `WeddingJob` : le `wedding_id` est capturé à la création du job, pendant que le contexte existe
 * (fail-closed : créer un job de mariage hors contexte lève `MissingWeddingContext`), et voyage dans le payload.
 * Il n'est pas public et ne s'écrit qu'une fois : un code qui tient le job ne peut pas le rediriger vers un autre
 * mariage (le middleware vérifie en plus que les modèles portés sont de ce mariage).
 *
 * ```php
 * final class SendReminder implements ShouldQueue, WeddingJob
 * {
 *     use CarriesWeddingId, Queueable;
 *
 *     public function __construct(public readonly string $guestId)
 *     {
 *         $this->captureWedding();
 *     }
 * }
 * ```
 *
 * Marche aussi sur un `Mailable` ou une `Notification` mis en file (le middleware lit l'objet enveloppé par
 * `SendQueuedMailable` et `SendQueuedNotifications`). Un job qui a besoin d'autres middlewares redéfinit
 * `middleware()` et garde `new RestoreWeddingContext` en premier.
 *
 * `failed()`, les callbacks `catch()` d'une chaîne et ceux d'un lot s'exécutent **hors** middleware, donc sans
 * contexte : ils entourent ce qui touche au mariage de `inWeddingContext()`.
 */
trait CarriesWeddingId
{
    private ?string $weddingId = null;

    protected function captureWedding(): void
    {
        if ($this->weddingId !== null) {
            throw new LogicException('The wedding of a job is set once, at creation.');
        }

        $this->weddingId = app(WeddingContext::class)->id();
    }

    public function weddingId(): ?string
    {
        return $this->weddingId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RestoreWeddingContext];
    }

    /**
     * Exécute `$callback` dans le mariage du job, avec les mêmes contrôles que le middleware : pour `failed()` et les
     * callbacks de chaîne ou de lot.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function inWeddingContext(Closure $callback): mixed
    {
        return (new RestoreWeddingContext)->handle($this, $callback);
    }
}
