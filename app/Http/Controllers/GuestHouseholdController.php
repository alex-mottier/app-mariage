<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\HouseholdGuard;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * « Ce n'est pas vous ? » (tâche 31c, S3) : POST protégé par CSRF (groupe `web`). La session est invalidée (vidée, nouvel
 * identifiant, nouveau jeton CSRF) puis le visiteur revient à l'accueil anonyme. `clearHistory` après `close()` (m121) : le drapeau vit dans la nouvelle session, et les entrées d'historique déjà chiffrées deviennent illisibles. Sans foyer, même réponse : rien à
 * apprendre pour un tiers.
 */
final readonly class GuestHouseholdController
{
    public function __construct(private WeddingContext $context, private HouseholdGuard $guard) {}

    public function forget(Request $request): RedirectResponse
    {
        $this->guard->close($request);
        Inertia::clearHistory();

        return redirect()->route('guest.home', ['slug' => $this->context->wedding()->slug], 303);
    }
}
