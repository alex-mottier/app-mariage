<?php

declare(strict_types=1);

namespace App\Auth;

use App\Domains\Guests\Public\Queries\ListHouseholdGroupIds;
use App\Support\Blocks\GuestViewer;
use App\Support\Tenancy\WeddingContext;

/**
 * Qui regarde le site du mariage (tâche 38a, S8) : le foyer de la session (garde `guest`, revérifié à chaque requête) et
 * ses groupes, lus dans le mariage du contexte. Jamais un identifiant pris dans la requête. Sans foyer reconnu : `null`,
 * visiteur anonyme (fail-closed). Sans état : en mode worker, rien ne survit à la requête.
 */
final readonly class GuestViewerResolver
{
    public function __construct(private HouseholdGuard $guard, private WeddingContext $context, private ListHouseholdGroupIds $groups) {}

    public function __invoke(): ?GuestViewer
    {
        // Le garde ne rend un foyer que si le mariage de la session est celui du contexte : on prend donc le mariage du contexte.
        $householdId = $this->guard->id();

        return $householdId === null
            ? null
            : new GuestViewer($this->context->id(), $householdId, ($this->groups)($householdId));
    }
}
