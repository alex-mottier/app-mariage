import { lazy, Suspense } from 'react';

const GroupPicker = lazy(() => import('@/guests/group-picker'));

/**
 * Sélecteur de groupes d'une personne à créer, chargé à la demande (import dynamique, tâche 24f) : la page la plus lourde
 * du back-office est au seuil de son budget de poids. La place est réservée pendant le chargement.
 */
export function NewPersonGroups(props: {
    prefix: string;
    value: readonly string[];
    error?: string;
    onChange: (groupIds: string[]) => void;
}) {
    return (
        <Suspense fallback={<div className="h-16" aria-hidden="true" />}>
            <GroupPicker {...props} />
        </Suspense>
    );
}
