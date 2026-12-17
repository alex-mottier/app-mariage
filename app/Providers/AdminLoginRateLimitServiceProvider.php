<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * `admin-login` (tâche 22a, S11, S19) : limite de débit de la connexion de la console, par adresse e-mail et IP (5 par minute)
 * et par IP seule (20 par minute, tous comptes). Fournisseur à part : la clé est un compteur de requêtes, jamais une donnée de
 * mariage (entrée de la liste blanche de `TenancyRuntimeTest`). Closure statique, aucun état capturé (Octane).
 */
final class AdminLoginRateLimitServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('admin-login', static function (Request $request): array {
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(5)->by('admin-login|'.mb_strtolower($request->string('email')->toString()).'|'.$ip),
                Limit::perMinute(20)->by('admin-login-ip|'.$ip),
            ];
        });
    }
}
