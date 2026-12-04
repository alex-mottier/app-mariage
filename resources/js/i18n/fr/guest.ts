import { common } from './common';

/** Dictionnaire du site invité (`<slug>.invites.`). Volontairement court : l'entrée invité est budgétée en poids. */
export const guest = {
    ...common,
    'guest.nav.label': 'Navigation',
    'guest.home.title': 'Bienvenue',
    'guest.home.intro':
        'Le site de notre mariage est en préparation. Revenez bientôt.',
    'guest.home.wedding': 'Site de {slug}',
    'guest.programme.empty': 'Aucun événement ne vous est encore attribué.',
    'guest.programme.when': '{day} à {hour}',
    'guest.programme.venue': '{name} · {address}',
    'guest.programme.map': 'Voir le plan d’accès',
    'guest.site.title': 'Notre mariage',
} as const;
