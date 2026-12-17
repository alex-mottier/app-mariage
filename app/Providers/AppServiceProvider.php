<?php

declare(strict_types=1);

namespace App\Providers;

use App\Auth\AdminGuard;
use App\Auth\HouseholdGuard;
use App\Auth\UuidUserProvider;
use App\Console\Local\DemoInvitationUrl;
use App\Domains\Access\Public\AccessMorphMap;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\CanAccessWedding;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Export\Public\ExportMorphMap;
use App\Http\View\GuestHeadComposer;
use App\Models\User;
use App\Support\Hosts\HostBoundSsrGateway;
use App\Support\Hosts\HostGroup;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingRequestMemo;
use App\Support\Tenancy\WeddingTables;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Ssr\HttpGateway;
use Laravel\Passkeys\Passkeys;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->confineAuthRoutesToBackOffice();

        // Mariage courant : `scoped`, donc recréé par Octane à chaque requête et à chaque job (S6). Jamais `singleton`.
        $this->app->scoped(WeddingContext::class);

        // Résultats propres au mariage courant, gardés le temps d'une requête ou d'un job (permissions résolues) : `scoped`.
        $this->app->scoped(WeddingRequestMemo::class);

        // Quelles tables portent `wedding_id` : lu une fois par requête ou par job (`scoped`), jamais gardé au-delà : un changement
        // de schéma (migration) ne doit pas rester invisible dans un worker qui tourne.
        $this->app->scoped(WeddingTables::class);

        // SSR : un serveur et un bundle par groupe d'hôtes (ADR 005).
        $this->app->singleton(HttpGateway::class, HostBoundSsrGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Comptes à clé UUID : un identifiant non UUID (ancien cookie, ancienne session) est « inconnu », jamais un 500.
        Auth::provider('eloquent-uuid', fn ($app, array $config): UuidUserProvider => new UuidUserProvider($app['hash'], $config['model']));
        Auth::extend('admin-session', function ($app, string $name, array $config): AdminGuard {
            $guard = new AdminGuard($name, Auth::createUserProvider($config['provider']) ?? throw new LogicException("Le garde {$name} n'a pas de fournisseur de comptes."), $app['session.store'], $app['request']);
            $guard->setCookieJar($app['cookie']);
            $guard->setDispatcher($app['events']);
            $guard->setRequest($app->refresh('request', $guard, 'setRequest'));

            return $guard;
        });
        Auth::extend('household-session', fn ($app): HouseholdGuard => $app->make(HouseholdGuard::class));
        $this->configureMorphMap();
        $this->configureDefaults();
        $this->configureWeddingRouting();
        View::composer('guest', GuestHeadComposer::class);
        $this->configureSsr();

        // Outil de développement qui affiche un jeton d'invitation : n'existe qu'en `local` (S2).
        if ($this->app->environment('local')) {
            $this->commands([DemoInvitationUrl::class]);
        }
    }

    /**
     * Table de correspondance des morphs (tâche 21, relecture sécurité tâche 16 m1) : un `morphTo` ne stocke que l'alias, et
     * une classe hors de la table est refusée (`ClassMorphViolationException`), jamais écrite en base sous son nom de classe.
     * Posée au démarrage, avant le premier `morphTo`. Chaque domaine déclare ses alias (`AccessMorphMap`) : ce fournisseur
     * ne référence aucun `Internal`. Un nouveau modèle sujet d'un événement d'audit ajoute son alias ici ou chez son domaine.
     */
    protected function configureMorphMap(): void
    {
        Relation::enforceMorphMap([
            'wedding' => Wedding::class,
            'person' => Person::class,
            'household' => Household::class,
            ...AccessMorphMap::aliases(),
            ...ExportMorphMap::aliases(),
        ]);
    }

    /**
     * `access-wedding` : accordé à un compte seulement s'il a une appartenance à ce mariage (tâche 18) ; refusé à
     * un visiteur. Pas de `Gate::before` : aucun rôle global (administrateur de la plateforme compris, S11) n'ouvre un
     * mariage.
     *
     * Une ability par permission du catalogue (`can:guests.view` sur une route de `/w/{wedding}`, tâche 20) : accordée
     * seulement si le résolveur (préréglage, grants de la personne et de ses groupes) l'a pour ce compte dans le mariage
     * du contexte ; sans contexte, elle échoue (fail-closed). Pas de `Gate::before` ni de `Gate::after` (test d'archi).
     * La liaison d'un `Wedding` à une route est dans `Wedding::resolveRouteBinding()`, pas ici : aucune closure ne
     * doit capturer `$this->app` (l'application de base d'Octane, pas celle de la requête).
     */
    protected function configureWeddingRouting(): void
    {
        Gate::define('access-wedding', fn (?User $user, Wedding $wedding): bool => $user instanceof User && app(CanAccessWedding::class)($user, $wedding));

        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, static fn (User $user): bool => app(ResolvePermissions::class)($user)->has($permission));
        }
    }

    /**
     * Les routes d'authentification des paquets (Fortify, Passkeys) n'existent que sous l'hôte du back-office
     * (ADR 003) : jamais sur l'hôte admin ni sur un site invité. Passkeys n'a pas d'option de domaine ; ses routes
     * sont donc chargées par routes/web.php, dans le groupe du back-office.
     */
    protected function confineAuthRoutesToBackOffice(): void
    {
        config(['fortify.domain' => config('hosts.app')]);

        Passkeys::ignoreRoutes();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        if (is_string($hotFile = config('app.vite_hot_file')) && $hotFile !== '') {
            Vite::useHotFile($hotFile);
        }

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * SSR par entrée (S4, S8) : le back-office et le site invité ont chacun leur bundle et leur serveur (voir
     * `HostBoundSsrGateway`) ; la console admin n'en a pas. Un hôte inconnu non plus. La condition est une closure
     * relue à chaque requête (aucun état partagé en mode worker) ; elle respecte aussi `inertia.ssr.enabled`.
     */
    private function configureSsr(): void
    {
        Inertia::disableSsr(
            fn (): bool => ! config('inertia.ssr.enabled', true)
                || ! in_array(HostGroup::fromHost(request()->getHost()), [HostGroup::BackOffice, HostGroup::Guest], true),
        );
    }
}
