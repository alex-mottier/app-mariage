<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AdminSessionController;
use App\Http\Middleware\EnsurePlatformAdmin;
use Illuminate\Support\Facades\Route;

/*
 * Console plateforme : chargé sous l'hôte `hosts.admin` (ADR 003). Aucune route du back-office ni du site
 * invité n'y est servie. Page rendue par l'entrée Vite admin (resources/js/admin.tsx).
 *
 * Garde `admin` dédié (tâche 22a, S11), jamais `web` ni `auth` : seule la connexion est publique ; tout le reste passe par
 * `platform.admin` (garde `admin` + `is_platform_admin` revérifié à chaque requête). TOTP obligatoire : tâche 23a.
 */

Route::get('login', [AdminSessionController::class, 'create'])->name('admin.login');
Route::post('login', [AdminSessionController::class, 'store'])->middleware('throttle:admin-login')->name('admin.login.store');

Route::middleware(EnsurePlatformAdmin::class)->group(function (): void {
    Route::inertia('/', 'home')->name('admin.home');
    Route::post('logout', [AdminSessionController::class, 'destroy'])->name('admin.logout');
});
