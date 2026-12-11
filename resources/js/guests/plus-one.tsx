import { Badge } from '@/components/ui/badge';
import { lazy, Suspense } from 'react';
import type { MemberFields } from '@/guests/household-form';
import { t } from '@/guests/t';

/** Ce que les DTO du serveur disent du +1 d'une personne (32c2) : accord, nom de son +1, prénom de celle qui l'amène. */
export type PlusOneInfo = {
    plusOneAllowed: boolean;
    plusOneName: string | null;
    plusOneOfName: string | null;
};

/** Texte court du +1 d'une personne : « +1 de Marie » pour un +1, son nom si elle en a un, « +1 accordé » sinon ; `null` sans +1. */
export function plusOneLabel(info: PlusOneInfo): string | null {
    if (info.plusOneOfName !== null) {
        return t('guests.plusOne.of', { name: info.plusOneOfName });
    }

    if (info.plusOneName !== null) {
        return t('guests.plusOne.named', { name: info.plusOneName });
    }

    return info.plusOneAllowed ? t('guests.plusOne.granted') : null;
}

/** Pastille du +1 d'une personne dans une liste ou une fiche ; rien sans +1. */
export function PlusOneBadge({ info }: { info: PlusOneInfo }) {
    const label = plusOneLabel(info);

    return label === null ? null : <Badge variant="outline">{label}</Badge>;
}

const PlusOneCheckbox = lazy(() => import('@/guests/plus-one-field'));

/**
 * Case « Peut venir accompagné(e) » d'une personne du formulaire, chargée à la demande (la case Radix pèse dans la page la plus
 * lourde du back-office, dont le budget n'a plus de marge) ; la place est réservée pendant le chargement. Un +1 n'en a pas.
 */
export function PlusOneField(props: {
    id: string;
    member: MemberFields;
    saved?: PlusOneInfo;
    error?: string;
    onChange: (change: Partial<MemberFields>) => void;
}) {
    if (props.saved?.plusOneOfName != null) {
        return null;
    }

    return (
        <Suspense fallback={<div className="h-14" aria-hidden="true" />}>
            <PlusOneCheckbox {...props} />
        </Suspense>
    );
}
