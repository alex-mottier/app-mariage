import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { t } from '@/admin/i18n';

// Chemins relatifs : la console est servie sur son propre hôte, et l'entrée `admin` n'importe ni Wayfinder ni le back-office.
const WEDDINGS_URL = '/weddings';

const fieldClass =
    'mt-1 block w-full rounded-md border border-border bg-background px-3 py-2 text-base text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

function FieldError({ name, message }: { name: string; message?: string }) {
    if (!message) {
        return null;
    }

    return (
        <p
            role="alert"
            data-test={`admin-error-${name}`}
            className="mt-1 text-sm text-destructive-foreground"
        >
            {message}
        </p>
    );
}

export default function WeddingsNew() {
    const [dateUndefined, setDateUndefined] = useState(false);

    return (
        <>
            <Head title={t('admin.weddingForm.head')} />
            <div className="mx-auto w-full max-w-xl">
                <h1 className="text-2xl font-semibold">
                    {t('admin.weddingForm.title')}
                </h1>
                <p className="mt-2 text-sm text-muted-foreground">
                    {t('admin.weddingForm.intro')}
                </p>
                <Form
                    action={WEDDINGS_URL}
                    method="post"
                    className="mt-6 space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <label className="block text-sm font-medium">
                                    {t('admin.weddingForm.partnerOne')}
                                    <input
                                        type="text"
                                        name="partner_one"
                                        required
                                        autoFocus
                                        maxLength={120}
                                        autoComplete="off"
                                        aria-invalid={!!errors.partner_one}
                                        className={fieldClass}
                                    />
                                    <FieldError
                                        name="partner_one"
                                        message={errors.partner_one}
                                    />
                                </label>
                                <label className="block text-sm font-medium">
                                    {t('admin.weddingForm.partnerTwo')}
                                    <input
                                        type="text"
                                        name="partner_two"
                                        required
                                        maxLength={120}
                                        autoComplete="off"
                                        aria-invalid={!!errors.partner_two}
                                        className={fieldClass}
                                    />
                                    <FieldError
                                        name="partner_two"
                                        message={errors.partner_two}
                                    />
                                </label>
                            </div>
                            <div>
                                <label className="block text-sm font-medium">
                                    {t('admin.weddingForm.date')}
                                    <input
                                        type="date"
                                        name="wedding_date"
                                        required={!dateUndefined}
                                        disabled={dateUndefined}
                                        aria-invalid={!!errors.wedding_date}
                                        className={`${fieldClass} disabled:opacity-50`}
                                    />
                                </label>
                                <label className="mt-2 flex min-h-11 items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={dateUndefined}
                                        onChange={(event) =>
                                            setDateUndefined(
                                                event.target.checked,
                                            )
                                        }
                                        data-test="admin-date-undefined"
                                        className="size-4"
                                    />
                                    {t('admin.weddingForm.dateUndefined')}
                                </label>
                                <FieldError
                                    name="wedding_date"
                                    message={errors.wedding_date}
                                />
                            </div>
                            <div>
                                <label className="block text-sm font-medium">
                                    {t('admin.weddingForm.slug')}
                                    <input
                                        type="text"
                                        name="slug"
                                        required
                                        maxLength={63}
                                        autoComplete="off"
                                        autoCapitalize="none"
                                        spellCheck={false}
                                        aria-invalid={!!errors.slug}
                                        aria-describedby="slug-hint"
                                        className={fieldClass}
                                    />
                                </label>
                                <p
                                    id="slug-hint"
                                    className="mt-1 text-xs text-muted-foreground"
                                >
                                    {t('admin.weddingForm.slugHint')}
                                </p>
                                <FieldError name="slug" message={errors.slug} />
                            </div>
                            <div className="flex flex-wrap items-center gap-4">
                                <button
                                    type="submit"
                                    disabled={processing}
                                    className="min-h-11 rounded-md bg-primary px-4 py-2 text-base font-medium text-primary-foreground disabled:opacity-60"
                                >
                                    {processing
                                        ? t('admin.weddingForm.processing')
                                        : t('admin.weddingForm.submit')}
                                </button>
                                <Link
                                    href={WEDDINGS_URL}
                                    data-test="admin-wedding-cancel"
                                    className="inline-flex min-h-11 items-center text-sm font-medium underline underline-offset-4"
                                >
                                    {t('admin.weddingForm.cancel')}
                                </Link>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
