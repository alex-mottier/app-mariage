<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Internal\Policies;

use App\Domains\Access\Public\Queries\IsCoupleMember;
use App\Models\User;

/**
 * Lecture du journal d'audit : réservée aux mariés (S12), c'est-à-dire aux comptes dont l'appartenance au mariage du
 * contexte a le préréglage « Mariés ». Ni un co-organisateur, ni un grant (une permission fine peut être accordée, pas
 * ce préréglage), ni l'admin de la plateforme (S11 : aucun rôle global n'ouvre un mariage). Aucune écriture par Policy :
 * le journal est en ajout seul.
 */
final class AuditEventPolicy
{
    public function viewAny(User $user): bool
    {
        return app(IsCoupleMember::class)($user);
    }
}
