<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Access\Public\Queries\ListUserWeddings;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Http\Data\AuthData;
use App\Http\Data\CanData;
use App\Http\Data\UserData;
use App\Models\User;
use App\Support\Hosts\HostGroup;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Vue racine par groupe d'hôtes (ADR 003) : une entrée Vite par groupe.
     */
    public function rootView(Request $request): string
    {
        return match (HostGroup::fromHost($request->getHost())) {
            HostGroup::Guest => 'guest',
            HostGroup::Admin => 'admin',
            default => 'app',
        };
    }

    /**
     * Props partagées (S8) : liste blanche minimale, DISTINCTE par groupe d'hôtes. Une prop n'est partagée que si
     * le groupe en a besoin : le site invité ne reçoit pas l'utilisateur. Toute clé
     * ajoutée ici doit l'être aussi dans tests/Feature/Shell/SharedPropsTest.php. Les valeurs sont des DTO, jamais
     * des modèles.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $shared = [...parent::share($request), 'name' => config('app.name')];

        return match (HostGroup::fromHost($request->getHost())) {
            HostGroup::Guest, HostGroup::Admin => $shared,
            default => [
                ...$shared,
                'auth' => new AuthData($request->user() instanceof User ? UserData::fromModel($request->user()) : null),
                // Mariages du compte (sélecteur, affiché seulement s'il y en a plusieurs) : slugs seulement.
                'weddings' => fn (): array => $request->user() instanceof User ? app(ListUserWeddings::class)($request->user()) : [],
                // Permissions du compte dans le mariage ouvert (tâche 20) : lue à la sérialisation, quand le contexte de
                // `/w/{wedding}` est posé. Hors mariage, tout est faux. Pour cacher l'interface, jamais une autorisation.
                'can' => fn (): CanData => CanData::fromSet(
                    $request->user() instanceof User && app(WeddingContext::class)->has()
                        ? app(ResolvePermissions::class)($request->user())
                        : null,
                ),
            ],
        };
    }
}
