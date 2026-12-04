import { common } from './common';

/** Dictionnaire de la console plateforme (`admin.`). */
export const admin = {
    ...common,
    'admin.title': 'Console plateforme',
    'admin.banner': 'Console plateforme : vous n’êtes dans aucun mariage.',
    'admin.home.intro':
        'La console plateforme arrive avec l’authentification renforcée.',
} as const;
