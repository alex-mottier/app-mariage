<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
 * Console plateforme : chargé sous l'hôte `hosts.admin` (ADR 003). Aucune route du back-office ni du site
 * invité n'y est servie. Authentification dédiée (TOTP obligatoire, S11) : tâche ultérieure.
 */

Route::get('/', fn () => response('admin', 200, ['Content-Type' => 'text/plain; charset=UTF-8']))
    ->name('admin.home');
