<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\PermissionResolver;
use App\Domains\Access\Public\Data\PermissionSet;
use App\Models\User;

/**
 * Query : permissions effectives d'un compte dans le **mariage du contexte** (préréglage + grants directs + grants des
 * groupes). Exige le contexte (fail-closed) ; un compte sans appartenance à ce mariage n'a aucune permission. Résultat
 * gardé pendant la requête. Les Policies de la tâche 20 s'appuient sur elle.
 */
final readonly class ResolvePermissions
{
    public function __construct(private PermissionResolver $resolver) {}

    public function __invoke(User $user): PermissionSet
    {
        return $this->resolver->for($user);
    }
}
