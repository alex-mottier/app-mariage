import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { t } from '@/admin/i18n';

export default function AdminLayout({ children }: { children: ReactNode }) {
    const { url, component } = usePage();
    const signedIn = ![
        'login',
        'two-factor-challenge',
        'two-factor-setup',
    ].includes(component);
    const path = url.split('?')[0];
    const entries = [
        { href: '/', label: t('admin.nav.home') },
        { href: '/weddings', label: t('admin.nav.weddings') },
    ];

    return (
        <div className="flex min-h-svh flex-col bg-background text-foreground">
            <a href="#content" className="sr-only focus:not-sr-only focus:p-3">
                {t('common.skipToContent')}
            </a>
            <div
                data-test="platform-banner"
                className="bg-accent px-6 py-1.5 text-xs font-medium text-accent-foreground"
            >
                {t('admin.banner')}
            </div>
            <header className="flex flex-wrap items-center gap-x-6 gap-y-2 border-b border-border px-6 py-3">
                <span className="font-display text-lg/6 font-semibold">
                    {t('admin.title')}
                </span>
                {signedIn && (
                    <nav
                        aria-label={t('admin.nav.label')}
                        className="flex gap-4"
                    >
                        {entries.map((entry) => (
                            <Link
                                key={entry.href}
                                href={entry.href}
                                data-test={`admin-nav-${entry.href === '/' ? 'home' : entry.href.slice(1)}`}
                                aria-current={
                                    path === entry.href ? 'page' : undefined
                                }
                                className="inline-flex min-h-11 items-center text-sm font-medium aria-[current=page]:underline aria-[current=page]:underline-offset-4"
                            >
                                {entry.label}
                            </Link>
                        ))}
                    </nav>
                )}
            </header>
            <main id="content" className="flex-1 px-6 py-8">
                {children}
            </main>
        </div>
    );
}
