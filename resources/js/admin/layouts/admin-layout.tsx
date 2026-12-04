import type { ReactNode } from 'react';
import { t } from '@/admin/i18n';

export default function AdminLayout({ children }: { children: ReactNode }) {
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
            <header className="border-b border-border px-6 py-3 font-display text-lg/6 font-semibold">
                {t('admin.title')}
            </header>
            <main id="content" className="flex-1 px-6 py-8">
                {children}
            </main>
        </div>
    );
}
