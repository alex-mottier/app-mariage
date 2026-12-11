import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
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

/**
 * Case « Peut venir accompagné(e) » d'une personne du formulaire. Un +1 n'en a pas (il ne peut pas amener un +1) ; le droit ne se
 * retire pas tant que son +1 existe (le serveur le refuse aussi : 422).
 */
export function PlusOneField({
    id,
    member,
    saved,
    error,
    onChange,
}: {
    id: string;
    member: MemberFields;
    saved?: PlusOneInfo;
    error?: string;
    onChange: (change: Partial<MemberFields>) => void;
}) {
    if (saved?.plusOneOfName != null) {
        return null;
    }

    const locked = saved?.plusOneName != null;

    return (
        <div className="space-y-1.5">
            <div className="flex items-center gap-2">
                <Checkbox
                    id={id}
                    checked={member.plus_one_allowed}
                    disabled={locked}
                    aria-describedby={`${id}-hint`}
                    onCheckedChange={(checked) =>
                        onChange({ plus_one_allowed: checked === true })
                    }
                    className="size-5"
                />
                <Label htmlFor={id}>{t('guests.plusOne.allow')}</Label>
            </div>
            <p id={`${id}-hint`} className="text-xs text-muted-foreground">
                {locked
                    ? t('guests.plusOne.locked', {
                          name: saved?.plusOneName ?? '',
                      })
                    : t('guests.plusOne.hint')}
            </p>
            <InputError message={error} id={`${id}-error`} role="alert" />
        </div>
    );
}
