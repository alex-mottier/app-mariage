/**
 * Entrée du site invité (`<slug>.invites.`). Contrainte (tâche 12, budget de poids) : n'importe ni shadcn (`@/components`),
 * ni le code du back-office (`@/layouts`, `@/pages`, `@/hooks`), ni Wayfinder (`@/routes`, `@/actions`, `@/wayfinder`).
 * Imports autorisés : `@/guest/*`, `@/i18n/*`, `@/lib/*`. Imposé par tests/Feature/Shell/EntryIsolationTest.php.
 */
import { createInertiaApp } from '@inertiajs/react';
import GuestLayout from '@/guest/layouts/guest-layout';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    pages: { path: './guest/pages' },
    layout: () => GuestLayout,
    strictMode: true,
});
