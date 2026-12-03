<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
 * Sites invités : chargé sous `{slug}.<hosts.guest_domain>` (ADR 003). Aucune route du back-office n'y est
 * servie. La résolution du mariage par slug et le contexte fail-closed arrivent en tâche 14 ; l'accueil réel
 * en tâche 30.
 */

Route::get('/', fn (string $slug) => response("guest:{$slug}", 200, ['Content-Type' => 'text/plain; charset=UTF-8']))
    ->name('guest.home');
