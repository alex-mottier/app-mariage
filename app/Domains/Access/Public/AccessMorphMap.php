<?php

declare(strict_types=1);

namespace App\Domains\Access\Public;

use App\Domains\Access\Internal\AccountInvitation;
use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use Illuminate\Database\Eloquent\Model;

/**
 * Alias de morphs des modèles d'Access (`Relation::enforceMorphMap`, tâche 21) : un domaine déclare ses types, le
 * fournisseur d'application les assemble sans référencer un `Internal`. Renvoie des noms de classes, jamais d'instance.
 */
final class AccessMorphMap
{
    /**
     * @return array<string, class-string<Model>>
     */
    public static function aliases(): array
    {
        return ['group' => Group::class, 'grant' => Grant::class, 'membership' => Membership::class, 'account_invitation' => AccountInvitation::class];
    }
}
