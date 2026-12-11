<?php

declare(strict_types=1);

namespace Tests\Support\Blocks;

use App\Http\Middleware\NoStoreResponses;
use App\Support\Blocks\DataProviders;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Middleware\EncryptHistory;

/**
 * Monte, pour UN test, le site invité de démonstration : la route `/demo/programme` sur l'hôte des sites du mariage et
 * le fournisseur de données fictif `household_events`. Rien de cela n'est dans `routes/` ni dans les fournisseurs de
 * l'application : le site réel arrive avec les tâches 30, 38 et 39.
 */
final class DemoSite
{
    public static function register(Application $app): void
    {
        $app->scoped(DataProviders::class, fn (Application $app): DataProviders => new DataProviders([
            $app->make(DemoHouseholdEventsProvider::class),
        ]));

        Route::middleware(['web', 'wedding.guest'])
            ->domain('{slug}.'.config('hosts.guest_domain'))
            ->where(['slug' => config()->string('hosts.slug_pattern')])
            ->get('/demo/programme', DemoProgrammeController::class);
    }

    /**
     * Page `/demo/session` sur la pile réelle du site du mariage (session, garde du foyer, `no-store`, historique chiffré) :
     * le foyer vient de la session, jamais de la requête.
     */
    public static function registerSession(): void
    {
        Route::middleware(['wedding.guest', 'web', 'guest.household', NoStoreResponses::class, EncryptHistory::class])
            ->domain('{slug}.'.config('hosts.guest_domain'))
            ->where(['slug' => config()->string('hosts.slug_pattern')])
            ->get('/demo/session', SessionSiteController::class);
    }
}
