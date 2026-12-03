<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Support\Tenancy\CarriesWeddingId;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Notification en file d'un mariage ; le canal de test note le mariage du contexte à l'envoi. */
final class WeddingNotification extends Notification implements ShouldQueue, WeddingJob
{
    use CarriesWeddingId, Queueable;

    /** @var list<string> */
    public static array $sentIn = [];

    public function __construct()
    {
        $this->captureWedding();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['wedding-test'];
    }

    public function send(): void
    {
        $context = app(WeddingContext::class);
        self::$sentIn[] = $context->has() ? $context->wedding()->slug : 'none';
    }
}
