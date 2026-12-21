<?php

declare(strict_types=1);

namespace App\Domains\Site\Public;

use App\Domains\Core\Public\Events\WeddingCreated;
use App\Domains\Site\Public\Listeners\ApplyStarterSiteOnWeddingCreated;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Câblage du domaine Site : site de départ (39a3), tout nouveau mariage, quel que soit le chemin de création, reçoit le modèle n° 1. */
class SiteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(WeddingCreated::class, [ApplyStarterSiteOnWeddingCreated::class, 'handle']);
    }
}
