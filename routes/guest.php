<?php

declare(strict_types=1);

use App\Http\Controllers\Guest\ProgrammeSpikeController;
use App\Http\Data\GuestWeddingData;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
 * Sites invités : chargé sous `{slug}.<hosts.guest_domain>` (ADR 003). Aucune route du back-office n'y est
 * servie. Le middleware `wedding.guest` (bootstrap/app.php) fixe le mariage courant d'après le sous-domaine, avant
 * la route : un slug sans mariage répond 404. Page rendue par l'entrée Vite invité (resources/js/guest.tsx), la
 * coquille de la tâche 12 ; l'accueil réel : tâche 30.
 */

Route::get('/', fn (string $slug) => Inertia::render('home', ['wedding' => new GuestWeddingData($slug)]))
    ->name('guest.home');

// Spike Puck (tâche 17, ADR 005) : bloc « Programme » par foyer. Jetable ; 404 hors `local`/`testing` (contrôleur).
Route::get('/demo/programme', ProgrammeSpikeController::class)->name('guest.spike.programme');
