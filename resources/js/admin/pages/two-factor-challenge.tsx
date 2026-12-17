import { Form, Head } from '@inertiajs/react';
import { t } from '@/admin/i18n';

// Chemin relatif : la console est servie sur son propre hôte (voir login.tsx).
const TOTP_URL = '/two-factor';

const fieldClass =
    'mt-1 block w-full rounded-md border border-border bg-background px-3 py-2 text-base tracking-widest text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

export default function TwoFactorChallenge() {
    return (
        <>
            <Head title={t('admin.totp.challenge.head')} />
            <div className="mx-auto w-full max-w-sm">
                <h1 className="font-display text-2xl font-semibold">
                    {t('admin.totp.challenge.title')}
                </h1>
                <p className="mt-2 text-sm text-muted-foreground">
                    {t('admin.totp.challenge.intro')}
                </p>
                <Form
                    action={TOTP_URL}
                    method="post"
                    resetOnError={['code']}
                    className="mt-6 space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <label className="block text-sm font-medium">
                                {t('admin.totp.code')}
                                <input
                                    type="text"
                                    name="code"
                                    required
                                    autoFocus
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    pattern="[0-9]{6}"
                                    maxLength={6}
                                    className={fieldClass}
                                />
                            </label>
                            {errors.code && (
                                <p
                                    role="alert"
                                    data-test="admin-totp-error"
                                    className="text-sm text-destructive-foreground"
                                >
                                    {errors.code}
                                </p>
                            )}
                            <button
                                type="submit"
                                disabled={processing}
                                className="w-full rounded-md bg-primary px-4 py-2 text-base font-medium text-primary-foreground disabled:opacity-60"
                            >
                                {processing
                                    ? t('admin.totp.processing')
                                    : t('admin.totp.challenge.submit')}
                            </button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
