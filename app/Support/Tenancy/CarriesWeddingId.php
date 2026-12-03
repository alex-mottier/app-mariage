<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

/**
 * Implémentation de `WeddingJob` : le `wedding_id` est capturé à la création du job, pendant que le contexte existe
 * (fail-closed : créer un job de mariage hors contexte lève `MissingWeddingContext`), et voyage dans le payload.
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
 * Un job qui a besoin d'autres middlewares redéfinit `middleware()` et garde `new RestoreWeddingContext` en premier.
 */
trait CarriesWeddingId
{
    public ?string $weddingId = null;

    protected function captureWedding(): void
    {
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
}
