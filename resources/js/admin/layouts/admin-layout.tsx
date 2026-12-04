import type { ReactNode } from 'react';
import { t } from '@/admin/i18n';

export default function AdminLayout({ children }: { children: ReactNode }) {
    return (
        <div className="flex min-h-svh flex-col bg-background text-foreground">
            <a href="#content" className="sr-only focus:not-sr-only focus:p-3">
                {t('common.skipToContent')}
            </a>
            <header className="border-b border-border px-6 py-3 font-medium">
                {t('admin.title')}
            </header>
            <main id="content" className="flex-1 px-6 py-8">
                {children}
            </main>
        </div>
    );
}
