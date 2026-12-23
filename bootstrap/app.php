<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureHostConfiguration;
use App\Http\Middleware\EnsureLocalEnvironment;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\NoIndex;
use App\Http\Middleware\NoReferrer;
use App\Http\Middleware\NoStoreResponses;
use App\Http\Middleware\RecordWeddingOpened;
use App\Http\Middleware\ResolveBackOfficeWedding;
use App\Http\Middleware\ResolveGuestHousehold;
use App\Http\Middleware\ResolveGuestWedding;
use App\Http\Middleware\StartHostBoundSession;
use App\Http\Middleware\ThrottleGuestInvitation;
use App\Http\Middleware\ThrottleGuestSite;
use App\Support\Hosts\HostGroup;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Inertia\Middleware\EncryptHistory;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Trois groupes de routes, un par hôte (ADR 003). Un groupe dont l'hôte n'est pas configuré n'existe pas.
            // Back-office : jamais mis en cache (S8). Historique Inertia chiffré sur tout l'hôte (m220), donc sur tout `w/{wedding}` :
            // l'écran des réponses porte des allergies ; vidé à la déconnexion (`LogoutResponse`).
            // `AuthenticateSession` (23c4, S19) : un mot de passe changé ou réinitialisé ferme les autres sessions du garde `web`.
            // Seulement ici et sur les routes de Fortify (`config/fortify.php`) : la console a sa propre empreinte (AdminTotp)
            // et le site du mariage son garde `guest`.
            Route::middleware(['web', AuthenticateSession::class, NoStoreResponses::class, EncryptHistory::class])
                ->domain(config()->string('hosts.app'))
                ->group(base_path('routes/web.php'));

            if (is_string($admin = config('hosts.admin'))) {
                // Console : jamais mise en cache non plus (S8).
                // Historique Inertia chiffré sur tout le groupe, comme le site invité (m291) : un poste partagé ne réaffiche rien par le bouton retour.
                Route::middleware(['web', NoStoreResponses::class, EncryptHistory::class])
                    ->domain($admin)
                    ->group(base_path('routes/admin.php'));
            }

            if (is_string($guestDomain = config('hosts.guest_domain'))) {
                // `wedding.guest` : le sous-domaine fixe le mariage courant de toute route invité (S5).
                // Historique Inertia chiffré (m121) : un téléphone prêté ne réaffiche pas les prénoms du foyer par le bouton retour.
                // Jamais mis en cache non plus (S8) : les pages deviennent personnalisées (invité reconnu, tâche 31).
                Route::middleware([ThrottleGuestSite::class, 'wedding.guest', 'web', 'guest.household', NoStoreResponses::class, EncryptHistory::class])
                    ->domain('{slug}.'.$guestDomain)
                    ->where(['slug' => config()->string('hosts.slug_pattern')])
                    ->group(base_path('routes/guest.php'));
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Garde de configuration des hôtes : première de la pile, y compris pour /up (ADR 003).
        $middleware->prepend(EnsureHostConfiguration::class);

        // Session liée à l'hôte, un cookie par groupe d'hôtes (ADR 003).
        $middleware->web(replace: [StartSession::class => StartHostBoundSession::class]);

        // Contexte de mariage (S5) : résolu avant `SubstituteBindings`, car les paramètres de route liés à un modèle
        // `BelongsToWedding` sont résolus pendant cette étape et exigent un contexte (fail-closed).
        $middleware->alias([
            'wedding.context' => ResolveBackOfficeWedding::class,
            'wedding.opened' => RecordWeddingOpened::class,
            'wedding.guest' => ResolveGuestWedding::class,
            'guest.household' => ResolveGuestHousehold::class,
            'no.referrer' => NoReferrer::class,
            'noindex' => NoIndex::class,
            'local' => EnsureLocalEnvironment::class,
        ]);
        // Garde d'environnement avant l'authentification : une route de développement répond 404, jamais une redirection.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EnsureLocalEnvironment::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveBackOfficeWedding::class);
        // Site invité (28c) : limite de débit puis contexte de mariage AVANT la session, pour qu'un 404 (slug inconnu ou non
        // publié) ne démarre ni n'écrive aucune session. Le contexte n'a pas besoin de la session ; un 404 lève avant elle.
        $middleware->prependToPriorityList(before: StartSession::class, prepend: ResolveGuestWedding::class);
        $middleware->prependToPriorityList(before: ResolveGuestWedding::class, prepend: ThrottleGuestSite::class);
        // Liens d'invitation (31b) : limite plus stricte, juste après celle du groupe (avant contexte et session).
        $middleware->prependToPriorityList(before: ResolveGuestWedding::class, prepend: ThrottleGuestInvitation::class);

        // Un visiteur sans session va à la connexion de SON hôte : la console n'envoie jamais vers celle du back-office (S11).
        $middleware->redirectGuestsTo(fn (Request $request): string => HostGroup::fromHost($request->getHost()) === HostGroup::Admin
            ? route('admin.login')
            : route('login'));

        $middleware->encryptCookies(except: ['appearance']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Après une erreur de validation, Laravel remet la saisie dans la session (`database`) sauf ces champs : un tableur collé
        // ou envoyé (tâche 25) et les contacts des membres d'un foyer sont des données de personnes (S12), comme les allergies (34b2 : tout le formulaire de santé est sous `health` ; les autres clés de `ForbiddenFields` ne sont pas masquées ici, pour ne pas effacer la saisie d'autres formulaires). `$dontFlash` d'une
        // FormRequest n'a aucun effet : seul ce réglage du gestionnaire d'exceptions compte.
        $exceptions->dontFlash(['text', 'file', 'members', 'phone', 'health']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
