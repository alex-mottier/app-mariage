<?php

declare(strict_types=1);

use App\Http\Controllers\GuestHomeController;
use App\Http\Controllers\GuestHouseholdController;
use App\Http\Controllers\GuestInvitationController;
use App\Http\Controllers\GuestPrivacyController;
use App\Http\Controllers\GuestRsvpController;
use App\Http\Middleware\ThrottleGuestInvitation;
use Illuminate\Support\Facades\Route;

/*
 * Sites invités : chargé sous `{slug}.<hosts.guest_domain>` (ADR 003). Aucune route du back-office n'y est
 * servie. Le middleware `wedding.guest` (bootstrap/app.php) fixe le mariage courant d'après le sous-domaine, avant
 * la route : un slug sans mariage répond 404. Page rendue par l'entrée Vite invité (resources/js/guest.tsx), la
 * coquille de la tâche 12. Un mariage non publié répond 404 comme un slug inconnu. Aucune route ne change d'état en GET
 * (S1).
 */

Route::get('/', GuestHomeController::class)->name('guest.home');

// Page de confidentialité (44b, C3) : publique, identique pour tous, lien dans le pied de page de chaque page. Chemin fixe : le pied de page le connaît (test).
Route::get('/confidentialite', GuestPrivacyController::class)->name('guest.privacy');

// « Ce n'est pas vous ? » (31c, S3) : POST (CSRF du groupe `web`), invalide la session du foyer.
Route::post('/non-merci', [GuestHouseholdController::class, 'forget'])->name('guest.household.forget');

// Écran « Répondre » (32b, S1) : GET sans effet de bord, lit le foyer de la session ; sans foyer reconnu, retour à l'accueil.
Route::get('/repondre', [GuestRsvpController::class, 'show'])->name('guest.rsvp');

// Réponses du foyer (32a, S3, m102) : POST (CSRF du groupe `web`), foyer pris dans la session ; limite de débit propre (`guest-rsvp`).
Route::post('/repondre', [GuestRsvpController::class, 'submit'])->middleware(['throttle:guest-rsvp', 'throttle:guest-health'])->name('guest.rsvp.submit');
// Accompagnant (+1) saisi par l'invité (32d) : même garde, même limite de débit ; foyer pris dans la session.

// Lien personnel d'un foyer (31a, S1-S3) : GET ne consomme rien ; le bouton des aperçus est un POST ; Referrer-Policy: no-referrer. Limite de débit propre
// aux liens (31b, `guest-invitation`), en plus de `guest-site`.
Route::middleware([ThrottleGuestInvitation::class, 'no.referrer'])->group(function (): void {
    Route::get('/i/{token}', [GuestInvitationController::class, 'show'])->name('guest.invitation');
    Route::post('/i/{token}', [GuestInvitationController::class, 'open'])->name('guest.invitation.open');
});
