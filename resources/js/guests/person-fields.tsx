import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { MemberFields } from '@/guests/household-form';
import { t } from '@/guests/t';

/** Un champ du panneau : libellé, saisie, message d'erreur. Partagé par la fiche du foyer et celle d'une personne. */
export function Field({
    id,
    label,
    error,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="space-y-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            <InputError message={error} id={`${id}-error`} role="alert" />
        </div>
    );
}

/**
 * Prénom, nom, type et contact d'une personne : les mêmes champs dans la fiche du foyer (une personne parmi d'autres) et dans
 * celle d'une personne seule (tâche 24d). Les identifiants de champ sont `<prefix>-first`, `-last`, `-kind`, `-email`,
 * `-phone` ; `error` rend le message d'un champ (`first_name`, `last_name`, `kind`, `email`, `phone`).
 */
export function PersonIdentityFields({
    prefix,
    member,
    error,
    onChange,
}: {
    prefix: string;
    member: MemberFields;
    error: (field: string) => string | undefined;
    onChange: (change: Partial<MemberFields>) => void;
}) {
    const id = (field: string) => `${prefix}-${field}`;

    return (
        <>
            <div className="grid grid-cols-2 gap-3">
                <Field
                    id={id('first')}
                    label={t('guests.field.firstName')}
                    error={error('first_name')}
                >
                    <Input
                        id={id('first')}
                        value={member.first_name}
                        required
                        maxLength={100}
                        autoComplete="off"
                        aria-invalid={error('first_name') !== undefined}
                        onChange={(event) =>
                            onChange({ first_name: event.target.value })
                        }
                    />
                </Field>
                <Field
                    id={id('last')}
                    label={t('guests.field.lastName')}
                    error={error('last_name')}
                >
                    <Input
                        id={id('last')}
                        value={member.last_name}
                        maxLength={100}
                        autoComplete="off"
                        aria-invalid={error('last_name') !== undefined}
                        onChange={(event) =>
                            onChange({ last_name: event.target.value })
                        }
                    />
                </Field>
            </div>
            <Field
                id={id('kind')}
                label={t('guests.field.kind')}
                error={error('kind')}
            >
                <Select
                    value={member.kind}
                    onValueChange={(kind) => {
                        if (kind === 'adult' || kind === 'child') {
                            onChange({ kind });
                        }
                    }}
                >
                    <SelectTrigger id={id('kind')} className="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="adult">
                            {t('guests.kind.adult')}
                        </SelectItem>
                        <SelectItem value="child">
                            {t('guests.kind.child')}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </Field>
            <Field
                id={id('email')}
                label={t('guests.field.email')}
                error={error('email')}
            >
                <Input
                    id={id('email')}
                    type="email"
                    value={member.email}
                    maxLength={254}
                    autoComplete="off"
                    aria-invalid={error('email') !== undefined}
                    onChange={(event) =>
                        onChange({ email: event.target.value })
                    }
                />
            </Field>
            <Field
                id={id('phone')}
                label={t('guests.field.phone')}
                error={error('phone')}
            >
                <Input
                    id={id('phone')}
                    type="tel"
                    value={member.phone}
                    maxLength={32}
                    autoComplete="off"
                    aria-invalid={error('phone') !== undefined}
                    onChange={(event) =>
                        onChange({ phone: event.target.value })
                    }
                />
            </Field>
        </>
    );
}
