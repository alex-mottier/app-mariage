import { auth } from './auth';
import { blocks } from './blocks';
import { common } from './common';
import { settings } from './settings';
import { shell } from './shell';

/** Dictionnaire du back-office (`app.`). Les textes de l'interface sont en français ; les clés en anglais. */
export const app = {
    ...common,
    ...blocks,
    ...auth,
    ...settings,
    ...shell,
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
