<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
 * Sites invités : chargé sous `{slug}.<hosts.guest_domain>` (ADR 003). Aucune route du back-office n'y est
 * servie. Le middleware `wedding.guest` (bootstrap/app.php) fixe le mariage courant d'après le sous-domaine, avant
 * la route : un slug sans mariage répond 404. L'accueil réel : tâche 30.
 */

Route::get('/', fn (string $slug) => response("guest:{$slug}", 200, ['Content-Type' => 'text/plain; charset=UTF-8']))
    ->name('guest.home');
