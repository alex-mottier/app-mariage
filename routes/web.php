<?php

declare(strict_types=1);

use App\Http\Controllers\AccessLinkController;
use App\Http\Controllers\AccountHomeController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\DesignReferenceController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventInvitationController;
use App\Http\Controllers\EventResponsesController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\GuestImportController;
use App\Http\Controllers\GuestListController;
use App\Http\Controllers\HouseholdController;
use App\Http\Controllers\HouseholdSuggestionController;
use App\Http\Controllers\InvitationLinkController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\PersonEventExceptionController;
use App\Http\Controllers\QrPdfController;
use App\Http\Controllers\SiteDraftController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TeamInvitationController;
use App\Http\Controllers\TeamMemberController;
use App\Http\Controllers\WeddingHomeController;
use App\Http\Controllers\WeddingPinController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\NewPasswordController;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Laravel\Fortify\RoutePath;

/*
 * Back-office : chargé par bootstrap/app.php sous l'hôte `hosts.app` (ADR 003).
 */

Route::inertia('/', 'welcome')->name('home');

// « Mot de passe oublié » et réinitialisation (tâche 23c2, A2, S19) : Fortify ne les limite pas. Mêmes adresse, contrôleur,
// nom et garde `guest` que ses routes, qu'elles remplacent (chargées après), avec le limiteur `password-reset` en plus.
Route::middleware(['guest:'.config()->string('fortify.guard'), 'throttle:password-reset'])->group(function (): void {
    Route::post(RoutePath::for('password.email', '/forgot-password'), [PasswordResetLinkController::class, 'store'])->name('password.email');
    Route::post(RoutePath::for('password.update', '/reset-password'), [NewPasswordController::class, 'store'])->name('password.update');
});

// Page « Accepter » d'un lien d'accès (tâche 22c2, S1, S11) : le GET n'use rien (robots d'aperçu), seul le POST consomme. Pas de
// `auth` : sans session, le POST mémorise l'adresse puis passe par la connexion. `noindex`, `no-referrer`, limites de débit (m319).
Route::middleware(['no.referrer', 'noindex'])->prefix('invitation')->group(function (): void {
    Route::get('indisponible', [AccessLinkController::class, 'unusable'])->middleware('throttle:access-link-page')->name('access-link.unusable');
    Route::get('reprendre', [AccessLinkController::class, 'resume'])->middleware('throttle:access-link-page')->name('access-link.resume');
    Route::get('{token}', [AccessLinkController::class, 'show'])->middleware('throttle:access-link-page')->name('access-link.show');
    Route::post('{token}', [AccessLinkController::class, 'accept'])->middleware('throttle:access-link-accept')->name('access-link.accept');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // Arrivée d'un compte (tâche 18e) : un mariage, son back-office ; plusieurs, « Mes mariages » ; aucun, un état vide.
    Route::get('dashboard', [AccountHomeController::class, 'dashboard'])->name('dashboard');

    // Lanceur « Mes mariages » (tâche 18d) : la liste vient de la prop partagée `weddings` (`ListUserWeddings`), donc
    // seulement les mariages du compte ; aucune donnée d'un mariage n'est lue ici, d'où pas de `wedding.context`.
    Route::get('weddings', [AccountHomeController::class, 'weddings'])->name('weddings.index');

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

        // Liste des invités (tâche 24a) : lecture seule, réservée à `guests.view` (S9) ; ni contact ni régime dans les props.
        Route::get('guests', GuestListController::class)->middleware('can:guests.view')->name('wedding.guests');

        // Import d'un tableur (tâche 25) : écriture réservée à `guests.edit` (S9, S15). L'import est cherché dans le mariage du contexte
        // (inconnu ou d'un autre mariage : 404, S5) ; le traitement se fait dans un job.
        Route::middleware('can:guests.edit')->prefix('guests/import')->group(function (): void {
            Route::get('/', [GuestImportController::class, 'show'])->name('wedding.guests.import');
            // Écritures limitées (S15) : l'envoi lit et décompresse le fichier pendant la requête. Limiteur `guest-import` (par compte et par mariage).
            Route::post('/', [GuestImportController::class, 'stage'])->middleware('throttle:guest-import')->name('wedding.guests.import.stage');
            Route::post('{import}', [GuestImportController::class, 'start'])->middleware('throttle:guest-import')->whereUuid('import')->name('wedding.guests.import.start');
            Route::delete('{import}', [GuestImportController::class, 'destroy'])->middleware('throttle:guest-import')->whereUuid('import')->name('wedding.guests.import.discard');
        });

        // Écritures du module Invités (tâches 24b et 26) : `guests.edit` (S9) et limite de débit par compte et par mariage
        // (`guests-write`, m62). L'identifiant du foyer ou du groupe est un UUID, cherché dans le mariage du contexte par l'Action
        // (inconnu ou d'un autre mariage : 404, S5). La fiche en lecture est le panneau de la liste. Les routes n'ouvrent aucune
        // transaction autour des Actions de droits (m45 : un refus journalisé dans une transaction annulée serait perdu).
        Route::middleware(['can:guests.edit', 'throttle:guests-write'])->prefix('guests')->group(function (): void {
            Route::post('households', [HouseholdController::class, 'store'])->name('wedding.households.store');
            Route::put('households/{household}', [HouseholdController::class, 'update'])->whereUuid('household')->name('wedding.households.update');
            Route::delete('households/{household}', [HouseholdController::class, 'destroy'])->whereUuid('household')->name('wedding.households.destroy');

            // Personne seule (tâche 24d) : ajouter un invité (foyer créé avec lui ou existant) et modifier sa fiche. Sans nom : le
            // client les appelle par l'action du contrôleur (`@/actions/…/PersonController`, dans le panneau chargé à la demande) ;
            // une route nommée entrerait dans l'objet `wedding` de Wayfinder et alourdirait l'entrée du back-office (budget de poids).
            Route::post('people', [PersonController::class, 'store']);
            Route::put('people/{person}', [PersonController::class, 'update'])->whereUuid('person');

            // Propositions de foyers (tâche 57b) : fusion d'une proposition ou de toutes, déplacement d'une personne. Sans nom, comme
            // les personnes : le client les appelle par l'action du contrôleur (budget de poids de l'entrée du back-office).
            Route::post('households/merge', [HouseholdSuggestionController::class, 'accept']);
            Route::post('households/merge-all', [HouseholdSuggestionController::class, 'acceptAll']);
            Route::post('people/{person}/move', [HouseholdSuggestionController::class, 'move'])->whereUuid('person');

            // Lien d'invitation du foyer (tâche 28a, S2) : le lien ne sort que par le POST `reveal` (réponse `no-store`).
            Route::prefix('households/{household}/invitation-link')->whereUuid('household')->group(function (): void {
                Route::post('/', [InvitationLinkController::class, 'store'])->name('wedding.invitation-link.issue');
                Route::post('regenerate', [InvitationLinkController::class, 'regenerate'])->name('wedding.invitation-link.regenerate');
                Route::delete('/', [InvitationLinkController::class, 'destroy'])->name('wedding.invitation-link.revoke');
                Route::post('reveal', [InvitationLinkController::class, 'reveal'])->name('wedding.invitation-link.reveal');
            });

            Route::post('groups', [GroupController::class, 'store'])->name('wedding.groups.store');
            Route::post('groups/{group}/people', [GroupController::class, 'addPeople'])->whereUuid('group')->name('wedding.groups.people.add');
            Route::delete('groups/{group}/people/{person}', [GroupController::class, 'removePerson'])->whereUuid(['group', 'person'])->name('wedding.groups.people.remove');
        });

        // PDF des QR des foyers (tâche 29, S16) : `wedding.export` (le PDF porte le lien de tous les foyers, S9). Génération dans un job,
        // téléchargement par cette route authentifiée (jamais d'URL publique du stockage), expiré après 48 h (410), chaque téléchargement audité.
        Route::middleware(['can:wedding.export', 'throttle:guests-write'])->prefix('guests/qr-pdf')->group(function (): void {
            Route::post('/', [QrPdfController::class, 'store'])->name('wedding.qr-pdf.store');
            Route::get('{export}', [QrPdfController::class, 'download'])->whereUuid('export')->name('wedding.qr-pdf.download');
        });

        // Événements (tâche 27a) : lecture et écriture réservées à `events.manage` (S9), écritures limitées comme celles des invités
        // (`guests-write`, par compte et par mariage). L'événement vient de l'URL en chaîne : l'Action le cherche dans le mariage du
        // contexte (inconnu ou d'un autre mariage : 404, S5).
        Route::middleware('can:events.manage')->prefix('events')->group(function (): void {
            Route::get('/', [EventController::class, 'index'])->name('wedding.events');

            Route::middleware('throttle:guests-write')->group(function (): void {
                Route::post('/', [EventController::class, 'store'])->name('wedding.events.store');
                Route::post('batch', [EventController::class, 'storeMany'])->name('wedding.events.store-many');
                Route::put('{event}', [EventController::class, 'update'])->whereUuid('event')->name('wedding.events.update');
                Route::delete('{event}', [EventController::class, 'destroy'])->whereUuid('event')->name('wedding.events.destroy');

                // Grille « qui est invité à quoi » (tâche 27b) : un groupe convié à un événement, ou retiré (idempotent).
                Route::put('{event}/groups/{group}', [EventInvitationController::class, 'invite'])->whereUuid(['event', 'group'])->name('wedding.events.groups.invite');
                Route::delete('{event}/groups/{group}', [EventInvitationController::class, 'uninvite'])->whereUuid(['event', 'group'])->name('wedding.events.groups.uninvite');

                // Exceptions par personne (tâche 27c, panneau du foyer) : même permission que la grille, car inviter une personne à un
                // événement est la même décision que d'y inviter son groupe ; `guests.edit` ne suffit pas à changer qui est invité à quoi.
                Route::put('{event}/people/{person}', [PersonEventExceptionController::class, 'set'])->whereUuid(['event', 'person'])->name('wedding.events.people.except');
                Route::delete('{event}/people/{person}', [PersonEventExceptionController::class, 'clear'])->whereUuid(['event', 'person'])->name('wedding.events.people.clear');
            });
        });

        // Réponses par événement (tâche 35a) : lecture seule, `rsvp.manage` (S9). Route non nommée (poids de l'entrée, comme `people`).
        Route::get('events/{event}/responses', [EventResponsesController::class, 'show'])->middleware('can:rsvp.manage')->whereUuid('event');

        // Brouillon du site (tâche 39a1) : `site.edit` (S9), écritures limitées comme celles des invités (`guests-write`, par compte et par
        // mariage). Sans nom : le client (éditeur, chargé à la demande) l'appelle par l'action du contrôleur ; une route nommée alourdirait
        // l'objet `wedding` de Wayfinder (budget de poids). Le corps est le document de site lui-même ; la page vient de l'URL.
        Route::put('site/pages/{page}', [SiteDraftController::class, 'update'])
            ->middleware(['can:site.edit', 'throttle:guests-write'])
            ->where('page', '[a-z0-9]+(?:-[a-z0-9]+)*');

        // Équipe (tâche 55b2b) : lecture et retrait réservés à `team.manage` ; le retrait est limité (`team-write`, m45).
        Route::middleware('can:team.manage')->prefix('team')->group(function (): void {
            Route::get('/', [TeamController::class, 'index'])->name('wedding.team');
            Route::post('invitations', [TeamInvitationController::class, 'store'])->middleware('throttle:team-write');
            Route::delete('{membership}', [TeamMemberController::class, 'destroy'])->middleware('throttle:team-write')->whereUuid('membership');
        });

        // Journal d'audit (tâche 55d) : lecture seule, mariés seulement (`AuditEventPolicy::viewAny`, vérifiée par la Query : refus 403).
        Route::get('audit-log', [AuditLogController::class, 'index'])->name('wedding.audit-log');

        // Épinglés du compte (tâche 18e) : POST seulement ; le compte est celui de la session, le mariage celui du contexte.
        Route::post('pin', [WeddingPinController::class, 'store'])->name('wedding.pin');
        Route::post('unpin', [WeddingPinController::class, 'destroy'])->name('wedding.unpin');
    });

// Routes Passkeys du paquet : désactivées globalement (AppServiceProvider), chargées ici sous l'hôte du back-office.
require base_path('vendor/laravel/passkeys/routes/routes.php');

require __DIR__.'/settings.php';
