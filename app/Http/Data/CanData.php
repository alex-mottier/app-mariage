<?php

declare(strict_types=1);

namespace App\Http\Data;

use App\Domains\Access\Public\Data\PermissionSet;
use App\Domains\Access\Public\Permission;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Prop partagée `can` du back-office (S8, S9) : une valeur booléenne par permission du catalogue, pour le mariage
 * ouvert. Hors d'un mariage, tout est `false`. L'interface s'en sert pour **cacher** (jamais griser) ce qui est interdit ;
 * ce n'est qu'un confort : chaque route refuse côté serveur (`can:<permission>`).
 */
#[TypeScript]
final class CanData extends Data
{
    /**
     * @param  array<string, bool>  $permissions  clé = valeur de `Permission` (`guests.view`)
     */
    public function __construct(public array $permissions) {}

    public static function fromSet(?PermissionSet $set): self
    {
        $permissions = [];

        foreach (Permission::cases() as $permission) {
            $permissions[$permission->value] = $set instanceof PermissionSet && $set->has($permission);
        }

        return new self($permissions);
    }
}
