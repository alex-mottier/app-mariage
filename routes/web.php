<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
 * Back-office : chargé par bootstrap/app.php sous l'hôte `hosts.app` (ADR 003).
 */

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

// Routes Passkeys du paquet : désactivées globalement (AppServiceProvider), chargées ici sous l'hôte du back-office.
require base_path('vendor/laravel/passkeys/routes/routes.php');

require __DIR__.'/settings.php';
