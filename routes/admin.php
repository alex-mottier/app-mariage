<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
 * Console plateforme : chargé sous l'hôte `hosts.admin` (ADR 003). Aucune route du back-office ni du site
 * invité n'y est servie. Page rendue par l'entrée Vite admin (resources/js/admin.tsx). Authentification
 * dédiée (TOTP obligatoire, S11) : tâche ultérieure.
 */

Route::inertia('/', 'home')->name('admin.home');
