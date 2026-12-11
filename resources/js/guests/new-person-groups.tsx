import { lazy, Suspense } from 'react';
import type { GroupSelection } from '@/guests/group-picker';

const GroupPicker = lazy(() => import('@/guests/group-picker'));

/**
 * Contrôle de groupes d'une personne à créer, chargé à la demande (import dynamique, tâche 24f) : la page la plus lourde
 * du back-office est au seuil de son budget de poids. La place est réservée pendant le chargement.
 */
export function NewPersonGroups(props: {
    idPrefix: string;
    value: GroupSelection;
    error?: string;
    onChange: (selection: GroupSelection) => void;
}) {
    return (
        <Suspense fallback={<div className="h-28" aria-hidden="true" />}>
            <GroupPicker {...props} />
        </Suspense>
    );
}
