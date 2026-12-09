<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public;

use App\Domains\Access\Public\GrantSource;
use App\Domains\Access\Public\Permission;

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
    case GroupMemberRemoved = 'group.member_removed';
    case HouseholdDeleted = 'household.deleted';

    /**
     * Liste blanche des clés de `meta` de l'action (S12) : clé => type. Type = `'uuid'`, `'int'`, `'bool'`, le nom d'une
     * énumération adossée (valeur ou cas admis) ou une liste de constantes. Toute autre clé, toute chaîne libre est refusée
     * par `RecordAuditEvent`. Une nouvelle action déclare ici ses clés avant son premier appelant. Toutes les clés sont
     * facultatives.
     *
     * @return array<string, string|list<string>>
     */
    public function metaSchema(): array
    {
        return match ($this) {
            self::GrantAdded => ['permission' => Permission::class, 'source' => GrantSource::class],
            self::GrantRemoved => ['permission' => Permission::class],
            self::GrantRefused => ['rule' => self::REFUSAL_RULES, 'permission' => Permission::class],
            self::GroupMemberAdded => ['person_id' => 'uuid'],
            self::GroupMemberRemoved => ['person_id' => 'uuid'],
            self::GroupMemberRefused => ['rule' => self::REFUSAL_RULES],
            self::HouseholdDeleted => ['members' => 'int'],
        };
    }

    /** Règles de refus connues des Actions de droits. */
    private const array REFUSAL_RULES = ['not_held', 'own_rights', 'not_allowed'];
}
