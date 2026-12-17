import { Form, Head } from '@inertiajs/react';
import { t } from '@/admin/i18n';

// Chemins relatifs : la console est servie sur son propre hôte, et l'entrée `admin` n'importe ni Wayfinder ni le back-office.
const LOGIN_URL = '/login';

const fieldClass =
    'mt-1 block w-full rounded-md border border-border bg-background px-3 py-2 text-base text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

export default function Login() {
    return (
        <>
            <Head title={t('admin.login.head')} />
            <div className="mx-auto w-full max-w-sm">
                <h1 className="font-display text-2xl font-semibold">
                    {t('admin.login.title')}
                </h1>
                <p className="mt-2 text-sm text-muted-foreground">
                    {t('admin.login.intro')}
                </p>
                <Form
                    action={LOGIN_URL}
                    method="post"
                    resetOnSuccess={['password']}
                    className="mt-6 space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <label className="block text-sm font-medium">
                                {t('admin.login.email')}
                                <input
                                    type="email"
                                    name="email"
                                    required
                                    autoFocus
                                    autoComplete="username"
                                    className={fieldClass}
                                />
                            </label>
                            <label className="block text-sm font-medium">
                                {t('admin.login.password')}
                                <input
                                    type="password"
                                    name="password"
                                    required
                                    autoComplete="current-password"
                                    className={fieldClass}
                                />
                            </label>
                            {errors.email && (
                                <p
                                    role="alert"
                                    data-test="admin-login-error"
                                    className="text-sm text-destructive-foreground"
                                >
                                    {errors.email}
                                </p>
                            )}
                            <button
                                type="submit"
                                disabled={processing}
                                className="w-full rounded-md bg-primary px-4 py-2 text-base font-medium text-primary-foreground disabled:opacity-60"
                            >
                                {processing
                                    ? t('admin.login.processing')
                                    : t('admin.login.submit')}
                            </button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
