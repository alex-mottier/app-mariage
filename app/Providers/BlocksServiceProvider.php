<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Blocks\BlockSchema;
use App\Support\Blocks\ContentMigrator;
use App\Support\Blocks\DataProviders;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Blocs du site (ADR 005). Tout est `scoped` : les services lisent le mariage courant, donc rien ne doit survivre à la
 * requête sous Octane (S6). Aucun fournisseur de données n'est encore branché : `household_events` (foyers, événements)
 * arrive avec les tâches 24, 27 et 38 ; les tests montent un fournisseur fictif (`Tests\Support\Blocks\DemoSite`).
 */
class BlocksServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(BlockSchema::class, fn (): BlockSchema => BlockSchema::default());

        // Aucune migration de contenu tant que le schéma est en version 1 : ajouter ici les `ContentMigration` d'une rupture.
        $this->app->scoped(ContentMigrator::class, fn (Application $app): ContentMigrator => new ContentMigrator($app->make(BlockSchema::class)->version(), []));

        $this->app->scoped(DataProviders::class, fn (): DataProviders => new DataProviders([]));
    }
}
