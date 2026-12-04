<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Blocks\BlockSchema;
use App\Support\Blocks\DataProviders;
use App\Support\Blocks\Spike\SpikeHouseholdEventsProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Blocs du site (ADR 005). Tout est `scoped` : les services lisent le mariage courant, donc rien ne doit survivre à la
 * requête sous Octane (S6). Les fournisseurs de données sont les fictifs du spike, jusqu'aux tâches 24, 27 et 38.
 */
class BlocksServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(BlockSchema::class, fn (): BlockSchema => BlockSchema::default());

        $this->app->scoped(DataProviders::class, fn (Application $app): DataProviders => new DataProviders([
            $app->make(SpikeHouseholdEventsProvider::class),
        ]));
    }
}
