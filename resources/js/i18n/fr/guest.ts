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
    'guest.footer.privacy': 'Confidentialité',
    'guest.privacy.title': 'Confidentialité',
    'guest.privacy.draft':
        'Texte provisoire, en attente de relecture juridique.',
    'guest.privacy.intro':
        'Ce site sert à organiser notre mariage. Voici ce que nous faisons de vos informations.',
    'guest.privacy.who.title': 'Qui est responsable',
    'guest.privacy.who.body':
        'Les mariés décident de l’usage des informations de leurs invités. La plateforme qui héberge ce site les traite pour leur compte, en Suisse.',
    'guest.privacy.who.bodyNames':
        'Les mariés ({names}) décident de l’usage des informations de leurs invités. La plateforme qui héberge ce site les traite pour leur compte, en Suisse.',
    'guest.privacy.data.title': 'Ce que nous gardons',
    'guest.privacy.data.body':
        'Votre nom, vos réponses à l’invitation et, si vous le choisissez, vos allergies ou votre régime. Rien d’autre n’est demandé.',
    'guest.privacy.health.title': 'Allergies et régimes',
    'guest.privacy.health.body':
        'Cette information est facultative. Elle n’est enregistrée que si vous cochez vous-même la case de consentement, jamais cochée d’avance. Elle est effacée peu après le mariage.',
    'guest.privacy.rights.title': 'Vos droits',
    'guest.privacy.rights.body':
        'Vous pouvez corriger ou effacer vos informations avec votre lien d’invitation, ou demander aux mariés de le faire.',
    'guest.privacy.consents.title': 'Textes de consentement en vigueur',
    'guest.privacy.consents.version': 'Version {version}, publiée le {day}',
    'guest.privacy.consent.health_allergies': 'Allergies et régime',
    'guest.privacy.consent.health_on_behalf':
        'Pour les autres personnes du foyer',
    'guest.privacy.back': 'Retour à l’accueil',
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
    'guest.rsvp.health.loadError':
        'L’étape « Allergies et régime » ne s’est pas chargée. Vous pouvez envoyer vos réponses sans elle, ou recharger la page.',
    'guest.rsvp.error.rateLimited':
        'Vous avez fait beaucoup d’envois en peu de temps. Patientez un moment puis réessayez : ce que vous avez saisi est toujours là.',
    'guest.companion.title': '{name}, venez-vous accompagné(e) ?',
    'guest.companion.yes': 'Oui, avec un accompagnant',
    'guest.companion.no': 'Non, je viens seul(e)',
    'guest.companion.firstName': 'Prénom de l’accompagnant',
    'guest.companion.lastName': 'Nom de l’accompagnant (facultatif)',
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
    'guest.repondre.deadline': 'Réponse attendue avant le {day}.',
    'guest.repondre.closed': 'Les réponses sont closes.',
    'guest.site.title': 'Notre mariage',
} as const;
