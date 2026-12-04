import { usePage } from '@inertiajs/react';

/**
 * Permissions du compte dans le mariage ouvert (prop partagée `can`, S9). Sert à **cacher** (jamais griser) ce qui est
 * interdit : ce n'est pas une autorisation, chaque route refuse côté serveur. Une permission inconnue vaut `false`.
 */
export type CanProp = { permissions: Record<string, boolean> };

export function canDo(can: CanProp | undefined, permission: string): boolean {
    return can?.permissions[permission] === true;
}

export function useCan(): (permission: string) => boolean {
    const { can } = usePage<{ can?: CanProp }>().props;

    return (permission) => canDo(can, permission);
}
