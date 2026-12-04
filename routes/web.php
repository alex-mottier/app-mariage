<?php

declare(strict_types=1);

use App\Http\Controllers\AccountHomeController;
use App\Http\Controllers\BlocksSpikeController;
use App\Http\Controllers\DesignReferenceController;
use App\Http\Controllers\WeddingHomeController;
use App\Http\Controllers\WeddingPinController;
use Illuminate\Support\Facades\Route;

/*
 * Back-office : chargé par bootstrap/app.php sous l'hôte `hosts.app` (ADR 003).
 */

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    // Arrivée d'un compte (tâche 18e) : un mariage, son back-office ; plusieurs, « Mes mariages » ; aucun, un état vide.
    Route::get('dashboard', [AccountHomeController::class, 'dashboard'])->name('dashboard');

    // Lanceur « Mes mariages » (tâche 18d) : la liste vient de la prop partagée `weddings` (`ListUserWeddings`), donc
    // seulement les mariages du compte ; aucune donnée d'un mariage n'est lue ici, d'où pas de `wedding.context`.
    Route::get('weddings', [AccountHomeController::class, 'weddings'])->name('weddings.index');

    // Spike Puck (tâche 17, ADR 005) : jetable, 404 hors `local`/`testing` (contrôleur).
    Route::get('demo/editor', [BlocksSpikeController::class, 'show'])->name('spike.editor.show');
    Route::post('demo/editor', [BlocksSpikeController::class, 'store'])->name('spike.editor.store');
});

// Page de référence visuelle du design system (tâche 12b) : 404 hors `local`, y compris sans session (le garde
// `local` passe avant `auth`, voir bootstrap/app.php).
Route::middleware(['local', 'auth', 'verified'])->get('design', DesignReferenceController::class)->name('design.reference');

// Back-office d'un mariage : `/w/{wedding}` (slug) fixe le mariage courant, après authentification (S5). Accès réservé
// aux comptes qui ont une appartenance (ability `access-wedding`, tâche 18) ; un slug inconnu ou interdit répond 404. Toute route d'un mariage
// vit dans ce groupe : un test vérifie que `w/{wedding}` n'existe nulle part ailleurs.
Route::prefix('w/{wedding}')
    ->middleware(['auth', 'verified', 'wedding.context', 'wedding.opened'])
    ->group(function (): void {
        // Accueil d'un mariage (tâche 18f) : cible du sélecteur de mariage. Les autres routes d'un mariage : tâches suivantes.
        Route::get('/', WeddingHomeController::class)->name('wedding.home');

        // Épinglés du compte (tâche 18e) : POST seulement ; le compte est celui de la session, le mariage celui du contexte.
        Route::post('pin', [WeddingPinController::class, 'store'])->name('wedding.pin');
        Route::post('unpin', [WeddingPinController::class, 'destroy'])->name('wedding.unpin');
    });

// Routes Passkeys du paquet : désactivées globalement (AppServiceProvider), chargées ici sous l'hôte du back-office.
require base_path('vendor/laravel/passkeys/routes/routes.php');

require __DIR__.'/settings.php';
