<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use App\Domains\Access\Public\Permission;

/**
 * Permissions effectives d'un compte dans un mariage (préréglage, grants directs et grants des groupes). Immuable ;
 * vide pour un compte sans appartenance (refus par défaut).
 */
final readonly class PermissionSet
{
    /** @var array<string, Permission> */
    private array $byValue;

    /**
     * @param  iterable<Permission>  $permissions
     */
    public function __construct(iterable $permissions = [])
    {
        $byValue = [];

        foreach ($permissions as $permission) {
            $byValue[$permission->value] = $permission;
        }

        $this->byValue = $byValue;
    }

    public function has(Permission $permission): bool
    {
        return isset($this->byValue[$permission->value]);
    }

    /**
     * @return list<Permission>
     */
    public function all(): array
    {
        return array_values($this->byValue);
    }

    /**
     * @return list<string>
     */
    public function values(): array
    {
        return array_keys($this->byValue);
    }
}
