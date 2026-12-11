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
    'guest.home.answer': 'Répondre',
    'guest.home.edit': 'Modifier mes réponses',
    'guest.home.answers': 'Voir mes réponses',
    'guest.rsvp.title': 'Votre réponse',
    'guest.rsvp.for': 'Vous répondez pour {names}.',
    'guest.rsvp.intro':
        'Nous avons déjà mis « Oui » partout. Touchez un nom pour changer sa réponse, puis envoyez.',
    'guest.rsvp.intro.deadline':
        'Nous avons déjà mis « Oui » partout. Touchez un nom pour changer sa réponse, puis envoyez avant le {day}.',
    'guest.rsvp.closed':
        'Les réponses sont closes. Voici ce que vous nous avez dit.',
    'guest.rsvp.yes': 'Oui',
    'guest.rsvp.no': 'Non',
    'guest.rsvp.sendAll': 'Tout est bon, envoyer',
    'guest.rsvp.send': 'Envoyer mes réponses',
    'guest.rsvp.sent':
        'Merci, vos réponses sont enregistrées. Vous pouvez les changer jusqu’à la date limite.',
    'guest.rsvp.back': 'Retour à l’accueil',
    'guest.rsvp.error.closed':
        'Les réponses sont closes : nous ne pouvons plus rien enregistrer.',
    'guest.rsvp.error.refused':
        'Nous n’avons pas pu enregistrer vos réponses. Rechargez la page puis réessayez.',
    'guest.companion.title': '{name}, venez-vous accompagné(e) ?',
    'guest.companion.yes': 'Oui, avec un accompagnant',
    'guest.companion.no': 'Non, je viens seul(e)',
    'guest.companion.firstName': 'Prénom de l’accompagnant',
    'guest.companion.lastName': 'Nom de l’accompagnant (facultatif)',
    'guest.companion.save': 'Enregistrer l’accompagnant',
    'guest.companion.saveAlone': 'Finalement je viens seul(e)',
    'guest.companion.pending':
        'Enregistrez d’abord votre accompagnant, puis envoyez vos réponses.',
    'guest.companion.error.closed':
        'Les réponses sont closes : nous ne pouvons plus rien changer.',
    'guest.companion.error.full':
        'Il n’y a plus de place pour un accompagnant. Contactez les mariés.',
    'guest.companion.error.name':
        'Indiquez un prénom en texte simple (100 caractères au plus), sans < ni >.',
    'guest.companion.error.refused':
        'Nous n’avons pas pu enregistrer votre accompagnant. Rechargez la page puis réessayez.',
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
