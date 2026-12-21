<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Site\Public\Providers\HouseholdEventsProvider;
use App\Domains\Site\Public\Providers\RsvpDeadlineProvider;
use App\Support\Blocks\BlockSchema;
use App\Support\Blocks\ContentMigrator;
use App\Support\Blocks\DataProviders;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Blocs du site (ADR 005). Tout est `scoped` : les services lisent le mariage courant, donc rien ne doit survivre à la
 * requête sous Octane (S6). Fournisseurs de données (tâche 38b) : `household_events` et `rsvp_deadline`, qui lisent le foyer de la session
 * (`GuestViewer`) ; les tests de rendu fictif montent `Tests\Support\Blocks\DemoSite`.
 */
class BlocksServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(BlockSchema::class, fn (): BlockSchema => BlockSchema::default());

        // Aucune migration de contenu tant que le schéma est en version 1 : ajouter ici les `ContentMigration` d'une rupture.
        $this->app->scoped(ContentMigrator::class, fn (Application $app): ContentMigrator => new ContentMigrator($app->make(BlockSchema::class)->version(), []));

        $this->app->scoped(DataProviders::class, fn (Application $app): DataProviders => new DataProviders([
            $app->make(HouseholdEventsProvider::class),
            $app->make(RsvpDeadlineProvider::class),
        ]));
    }
}
