import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { t } from '@/guest/i18n';

export default function GuestLayout({ children }: { children: ReactNode }) {
    const { name } = usePage().props;

    return (
        <div className="flex min-h-svh flex-col bg-background text-foreground">
            <a href="#content" className="sr-only focus:not-sr-only focus:p-3">
                {t('common.skipToContent')}
            </a>
            <header className="border-b border-border px-4 py-3 text-center text-lg font-medium">
                {name}
            </header>
            <main
                id="content"
                className="mx-auto w-full max-w-xl flex-1 px-4 py-8"
            >
                {children}
            </main>
        </div>
    );
}
