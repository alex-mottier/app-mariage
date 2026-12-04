import type { ReactNode } from 'react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { t } from '@/i18n';
import { BottomBar } from '@/shell/bottom-bar';
import { CommandSlot } from '@/shell/command-slot';
import { SidePanel } from '@/shell/side-panel';
import { Sidebar } from '@/shell/sidebar';
import { WeddingSwitcher } from '@/shell/wedding-switcher-select';
import type { BreadcrumbItem } from '@/types';

/**
 * Coquille du back-office (ux.md) : barre latérale (desktop), barre basse (mobile), recherche ⌘K en haut, zone
 * panneau à droite pilotée par l'URL. Le contenu de la page passe en `children`.
 */
export function ShellLayout({
    children,
    breadcrumbs = [],
}: {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
}) {
    return (
        <div className="flex min-h-svh bg-background text-foreground">
            <a
                href="#content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-background focus:p-3"
            >
                {t('common.skipToContent')}
            </a>
            <Sidebar />
            <div className="flex min-w-0 flex-1 flex-col">
                <header className="flex h-14 shrink-0 items-center gap-3 border-b border-border px-4">
                    <WeddingSwitcher />
                    <CommandSlot />
                </header>
                {breadcrumbs.length > 0 && (
                    <div className="border-b border-border px-4 py-2">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    </div>
                )}
                <div className="flex min-h-0 flex-1">
                    <main
                        id="content"
                        className="min-w-0 flex-1 overflow-x-clip pb-20 md:pb-0"
                    >
                        {children}
                    </main>
                    <SidePanel />
                </div>
            </div>
            <BottomBar />
        </div>
    );
}
