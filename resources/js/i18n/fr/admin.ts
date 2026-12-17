import { common } from './common';

/** Dictionnaire de la console plateforme (`admin.`). */
export const admin = {
    ...common,
    'admin.title': 'Console plateforme',
    'admin.banner': 'Console plateforme : vous n’êtes dans aucun mariage.',
    'admin.home.intro':
        'Vous êtes connecté à la console plateforme. Les outils de l’équipe arrivent ici, étape par étape.',
    'admin.login.head': 'Connexion à la console',
    'admin.login.title': 'Connexion à la console plateforme',
    'admin.login.intro':
        'Réservée à l’équipe. Elle est distincte de la connexion des mariés : une session ouverte sur le back-office n’y donne pas accès.',
    'admin.login.email': 'Adresse e-mail',
    'admin.login.password': 'Mot de passe',
    'admin.login.submit': 'Se connecter',
    'admin.login.processing': 'Connexion…',
    'admin.logout': 'Se déconnecter',
} as const;
