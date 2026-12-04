import { auth } from './auth';
import { blocks } from './blocks';
import { common } from './common';
import { settings } from './settings';

/** Dictionnaire du back-office (`app.`). Les textes de l'interface sont en français ; les clés en anglais. */
export const app = {
    ...common,
    ...blocks,
    ...auth,
    ...settings,
    'shell.nav.label': 'Navigation principale',
    'shell.nav.home': 'Accueil',
    'shell.nav.guests': 'Invités',
    'shell.nav.events': 'Événements',
    'shell.nav.site': 'Site',
    'shell.nav.planning': 'Planning',
    'shell.nav.settings': 'Réglages',
    'shell.nav.more': 'Plus',
    'shell.nav.soon': 'Bientôt disponible',
    'shell.mobileNav.label': 'Navigation mobile',
    'shell.search.placeholder': 'Rechercher…',
    'shell.search.open': 'Ouvrir la recherche',
    'shell.search.title': 'Recherche',
    'shell.search.description':
        'La recherche dans les invités et les fournisseurs arrive bientôt.',
    'shell.search.empty': 'Aucun résultat pour le moment.',
    'shell.panel.label': 'Panneau latéral',
    'shell.panel.close': 'Fermer le panneau',
    'shell.panel.unknown': 'Ce panneau n’existe pas.',
    'shell.weddings.label': 'Changer de mariage',
    'shell.weddings.placeholder': 'Choisir un mariage',
    'shell.user.menu': 'Menu du compte',
    'shell.user.settings': 'Réglages',
    'shell.user.logout': 'Se déconnecter',
    'shell.breadcrumbs.label': 'Fil d’Ariane',
    'welcome.head': 'Bienvenue',
    'welcome.title': 'Votre mariage, au même endroit',
    'welcome.text':
        'Invitations, réponses des invités, site du mariage et planning : tout se prépare ici.',
    'welcome.login': 'Connexion',
    'welcome.register': 'Créer un compte',
    'welcome.dashboard': 'Ouvrir mon espace',
    'dashboard.title': 'Accueil',
    'dashboard.welcome': 'Bienvenue sur votre espace.',
    'dashboard.empty':
        'Vos prochaines actions apparaîtront ici dès que vous aurez commencé la préparation.',
} as const;
