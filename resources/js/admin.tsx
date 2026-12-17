/**
 * Entrée de la console plateforme (`admin.`). Comme l'entrée invité, elle n'embarque ni le back-office ni shadcn :
 * la console est une application séparée (ux.md), son authentification (mot de passe puis TOTP, S11) a son propre code.
 */
import { createInertiaApp } from '@inertiajs/react';
import AdminLayout from '@/admin/layouts/admin-layout';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    pages: { path: './admin/pages' },
    layout: () => AdminLayout,
    strictMode: true,
});
