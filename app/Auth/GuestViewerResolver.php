<?php

declare(strict_types=1);

namespace App\Auth;

use App\Domains\Guests\Public\Queries\ListHouseholdGroupIds;
use App\Support\Blocks\GuestViewer;

/**
 * Qui regarde le site du mariage (tâche 38a, S8) : le foyer de la session (garde `guest`, revérifié à chaque requête) et
 * ses groupes (lus dans le mariage du contexte). Le mariage du visiteur est celui de la session. Jamais un identifiant pris dans la requête. Sans foyer reconnu : `null`,
 * visiteur anonyme (fail-closed). Sans état : en mode worker, rien ne survit à la requête.
 */
final readonly class GuestViewerResolver
{
    public function __construct(private HouseholdGuard $guard, private ListHouseholdGroupIds $groups) {}

    public function __invoke(): ?GuestViewer
    {
        // m181 : le mariage du visiteur vient de la SESSION (le foyer du garde), pas du contexte ; le contrôle d'`AudienceFilter` et
        // des fournisseurs (mariage du visiteur = mariage du contexte) reste ainsi une vraie défense en profondeur.
        $household = $this->guard->household();

        return $household === null
            ? null
            : new GuestViewer($household->weddingId, $household->householdId, ($this->groups)($household->householdId));
    }
}
