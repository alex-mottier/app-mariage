<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AdminSessionController;
use App\Http\Controllers\Admin\AdminTotpController;
use App\Http\Controllers\Admin\AdminWeddingListController;
use App\Http\Controllers\Admin\AdminWeddingShowController;
use App\Http\Controllers\Admin\CreateWeddingController;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Support\Hosts\Slug;
use Illuminate\Support\Facades\Route;

/*
 * Console plateforme : chargé sous l'hôte `hosts.admin` (ADR 003). Aucune route du back-office ni du site
 * invité n'y est servie. Page rendue par l'entrée Vite admin (resources/js/admin.tsx).
 *
 * Garde `admin` dédié (tâche 22a, S11), jamais `web` ni `auth` : seule la connexion est publique ; tout le reste passe par
 * `platform.admin` (garde `admin` + `is_platform_admin` revérifié à chaque requête). Le code à deux étapes (23a1) est obligatoire :
 * le mot de passe met le compte en attente (`two-factor`), seul le code ouvre le garde.
 */

Route::get('login', [AdminSessionController::class, 'create'])->name('admin.login');
Route::post('login', [AdminSessionController::class, 'store'])->middleware('throttle:admin-login')->name('admin.login.store');

Route::get('two-factor', [AdminTotpController::class, 'show'])->name('admin.totp');
Route::post('two-factor', [AdminTotpController::class, 'store'])->middleware('throttle:admin-login')->name('admin.totp.store');

Route::middleware(EnsurePlatformAdmin::class)->group(function (): void {
    Route::inertia('/', 'home')->name('admin.home');
    Route::get('weddings', [AdminWeddingListController::class, 'index'])->name('admin.weddings');
    Route::get('weddings/new', [CreateWeddingController::class, 'create'])->name('admin.weddings.create');
    Route::post('weddings', CreateWeddingController::class)->name('admin.weddings.store');
    Route::get('weddings/{slug}', [AdminWeddingShowController::class, 'show'])->where('slug', Slug::pattern())->name('admin.weddings.show');
    Route::post('weddings/{slug}/access-link', [AdminWeddingShowController::class, 'issueLink'])->where('slug', Slug::pattern())->name('admin.weddings.access-link');
    Route::post('logout', [AdminSessionController::class, 'destroy'])->name('admin.logout');
});
