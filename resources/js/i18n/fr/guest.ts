import { common } from './common';

/** Dictionnaire du site invité (`<slug>.invites.`). Volontairement court : l'entrée invité est budgétée en poids. */
export const guest = {
    ...common,
    'guest.nav.label': 'Navigation',
    'guest.home.title': 'Bienvenue',
    'guest.home.titleNames': 'Le mariage de {names}',
    'guest.home.namesJoin': '{one} et {two}',
    'guest.home.intro':
        'Nous sommes heureux de vous accueillir sur le site de notre mariage.',
    'guest.home.story.title': 'Notre histoire',
    'guest.home.story.body':
        'Le récit de notre histoire arrive bientôt. Revenez nous voir.',
    'guest.home.invitation.title': 'Vous avez une invitation ?',
    'guest.home.invitation.body':
        'Ouvrez le lien ou scannez le QR code reçu avec votre invitation pour voir le programme et répondre.',
    'guest.greeting.hello': 'Bonjour {names}',
    'guest.greeting.join': '{head} et {last}',
    'guest.greeting.separator': ', ',
    'guest.greeting.notYou': 'Ce n’est pas vous ?',
    'guest.invitation.title': 'Vous avez reçu une invitation',
    'guest.invitation.body':
        'Ouvrez votre invitation pour voir le programme et répondre.',
    'guest.invitation.open': 'Ouvrir mon invitation',
    'guest.programme.empty': 'Aucun événement ne vous est encore attribué.',
    'guest.programme.when': '{day} à {hour}',
    'guest.programme.venue': '{name} · {address}',
    'guest.programme.map': 'Voir le plan d’accès',
    'guest.site.title': 'Notre mariage',
} as const;
