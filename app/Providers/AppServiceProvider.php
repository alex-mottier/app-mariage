<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Tenancy\WeddingContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passkeys\Passkeys;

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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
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
}
