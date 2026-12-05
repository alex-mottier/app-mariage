<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public;

/**
 * Actions sensibles journalisées (S12, S9, S10, S11), en code : une valeur par intention, jamais une chaîne libre.
 * Les liens d'invitation, les exports et les contournements de l'admin plateforme ajouteront leurs cas avec leurs tâches.
 */
enum AuditAction: string
{
    case GrantAdded = 'grant.added';
    case GrantRemoved = 'grant.removed';
    case GrantRefused = 'grant.refused';
    case GroupMemberAdded = 'group.member_added';
    case GroupMemberRefused = 'group.member_refused';
}
