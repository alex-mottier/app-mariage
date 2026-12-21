/** Textes de l’étape des allergies du site invité : dictionnaire à part, chargé à la demande avec l’étape (l’entrée invité est budgétée en poids). */
export const guestHealth = {
    'guest.health.title': 'Allergies et régime',
    'guest.health.optional': '(facultatif)',
    'guest.health.intro':
        'Si quelqu’un a une allergie ou un régime à respecter, dites-le-nous : ce sera transmis aux mariés pour le repas. Vous pouvez passer cette étape.',
    'guest.health.field': 'Allergies et régime de {name}',
    'guest.health.placeholder': 'Par exemple : arachides, sans gluten',
    'guest.health.saved':
        'Déjà renseigné. Le champ reste vide pour ne rien afficher ; écrivez ici pour le remplacer.',
    'guest.health.clear': 'Effacer ce qui est renseigné pour {name}',
    'guest.health.clearing': 'Sera effacé à l’envoi.',
    'guest.health.keep': 'Garder',
    'guest.health.consent.legend': 'Votre accord',
    'guest.health.privacy': 'Lire la page de confidentialité',
    'guest.health.onBehalf.note':
        'Ces informations seront inscrites au nom de {name}.',
    'guest.health.noReferent':
        'Les allergies d’un enfant sont saisies par un adulte du foyer : il n’y en a pas ici, nous ne pouvons donc pas les enregistrer. Dites-le aux mariés.',
    'guest.health.result.saved': 'Enregistré pour {names}.',
    'guest.health.result.refused':
        'Refusé pour {names} : voir le message sous son champ. Le reste de vos réponses est conservé.',
    'guest.health.error.health_consent':
        'Cochez la case d’accord ci-dessous pour que nous puissions garder cette information.',
    'guest.health.error.health_on_behalf':
        'Cochez aussi la case qui concerne les autres personnes du foyer.',
    'guest.health.error.health_too_long':
        'Ce texte est trop long : 2 000 caractères au plus.',
    'guest.health.error.health_stale':
        'Le texte d’information a changé. Rechargez la page, relisez-le, puis réessayez.',
    'guest.health.error.health_unavailable':
        'Nous ne pouvons pas enregistrer les allergies pour le moment. Réessayez plus tard ou envoyez vos réponses sans elles.',
    'guest.health.error.health_refused':
        'Nous n’avons pas pu enregistrer cette information. Rechargez la page puis réessayez.',
} as const;
