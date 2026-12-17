import { Form, Head } from '@inertiajs/react';
import { t } from '@/admin/i18n';

// Chemin relatif : la console est servie sur son propre hôte (voir login.tsx).
const TOTP_URL = '/two-factor';

const fieldClass =
    'mt-1 block w-full rounded-md border border-border bg-background px-3 py-2 text-base tracking-widest text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

type Props = {
    /** Clé à saisir à la main si le QR ne peut pas être lu. */
    secret: string;
    /** Image SVG du QR (URL `data:`), jamais du HTML. */
    qr: string;
};

export default function TwoFactorSetup({ secret, qr }: Props) {
    return (
        <>
            <Head title={t('admin.totp.setup.head')} />
            <div className="mx-auto w-full max-w-sm">
                <h1 className="font-display text-2xl font-semibold">
                    {t('admin.totp.setup.title')}
                </h1>
                <p className="mt-2 text-sm text-muted-foreground">
                    {t('admin.totp.setup.intro')}
                </p>
                <ol className="mt-4 list-decimal space-y-2 pl-5 text-sm">
                    <li>{t('admin.totp.setup.step1')}</li>
                    <li>{t('admin.totp.setup.step2')}</li>
                </ol>
                <img
                    src={qr}
                    alt={t('admin.totp.setup.qrAlt')}
                    width={192}
                    height={192}
                    className="mt-4 rounded-md border border-border"
                />
                <p className="mt-3 text-sm text-muted-foreground">
                    {t('admin.totp.setup.manual')}
                </p>
                <code
                    data-test="admin-totp-secret"
                    className="mt-1 block rounded-md bg-muted px-3 py-2 text-sm break-all"
                >
                    {secret}
                </code>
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
                                    : t('admin.totp.setup.submit')}
                            </button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
