import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import type { MemberFields } from '@/guests/household-form';
import type { PlusOneInfo } from '@/guests/plus-one';
import { t } from '@/guests/t';

/**
 * La case elle-même (voir `PlusOneField`). Le droit ne se retire pas tant que le +1 existe (le serveur le refuse aussi : 422).
 */
export default function PlusOneCheckbox({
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
