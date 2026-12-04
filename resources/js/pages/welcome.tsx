import { Head, Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { t } from '@/i18n';
import { dashboard, login, register } from '@/routes';

export default function Welcome() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title={t('welcome.head')} />
            <main className="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 text-center md:p-10">
                <AppLogoIcon
                    className="size-10 fill-current text-foreground"
                    aria-hidden="true"
                />
                <div className="flex max-w-prose flex-col gap-3">
                    <h1 className="font-display text-[1.75rem]/[2.125rem] font-bold tracking-[-0.02em] max-md:text-2xl/[1.875rem]">
                        {t('welcome.title')}
                    </h1>
                    <p className="text-[0.9375rem]/6 text-muted-foreground">
                        {t('welcome.text')}
                    </p>
                </div>
                <div className="flex flex-col gap-3 max-md:w-full max-md:max-w-xs md:flex-row">
                    {auth.user ? (
                        <Button asChild>
                            <Link href={dashboard()}>
                                {t('welcome.dashboard')}
                            </Link>
                        </Button>
                    ) : (
                        <>
                            <Button asChild>
                                <Link href={login()}>{t('welcome.login')}</Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={register()}>
                                    {t('welcome.register')}
                                </Link>
                            </Button>
                        </>
                    )}
                </div>
            </main>
        </>
    );
}
