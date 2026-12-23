/** Textes de l'écran Journal d'audit (tâche 55d). */
export const auditLog = {
    'audit.pageTitle': 'Journal des actions',
    'audit.title': 'Journal des actions',
    'audit.intro':
        'Les actions sensibles sur votre mariage : droits accordés ou retirés, liens d’invitation, exports. Seuls les mariés voient cette page ; aucune donnée de santé n’y figure.',
    'audit.list.label':
        'Actions récentes, de la plus récente à la plus ancienne',
    'audit.pagination.label': 'Pages du journal',
    'audit.previous': 'Précédent',
    'audit.next': 'Suivant',
    'audit.page': 'Page {page} sur {count}',
    'audit.empty': 'Aucune action sensible n’a encore été enregistrée.',
    'audit.actor.platform': 'L’équipe de la plateforme',
    'audit.actor.unknown': 'Un compte supprimé',
    'audit.subject.removed': 'supprimé',
    'audit.person.unknown': 'une personne supprimée',
    'audit.permission.unknown': 'un droit',
    'audit.refusedDetail': 'Refusé : {reason}.',
    'audit.rule.not_held':
        'vous ne pouvez accorder que les droits que vous avez',
    'audit.rule.own_rights': 'on ne modifie pas ses propres droits',
    'audit.rule.not_allowed': 'action non autorisée',
    'audit.rule.last_couple': 'il faut toujours un compte pour les mariés',
    'audit.rule.couple_only': 'réservé aux mariés',
    'audit.rule.linked_account': 'le foyer est lié à un compte',
    'audit.rule.unknown': 'règle de protection',
    'audit.sentence.grant.added':
        '{actor} a accordé le droit « {permission} » à {subject}.',
    'audit.sentence.grant.removed':
        '{actor} a retiré le droit « {permission} » à {subject}.',
    'audit.sentence.grant.refused':
        '{actor} a tenté de modifier un droit : la demande a été refusée.',
    'audit.sentence.group.member_added':
        '{actor} a ajouté {person} au groupe {subject}.',
    'audit.sentence.group.member_removed':
        '{actor} a retiré {person} du groupe {subject}.',
    'audit.sentence.group.member_refused':
        '{actor} a tenté de modifier un groupe : la demande a été refusée.',
    'audit.sentence.household.deleted':
        '{actor} a supprimé un foyer ({count} personnes).',
    'audit.sentence.household.delete_refused':
        '{actor} a tenté de supprimer un foyer : la demande a été refusée.',
    'audit.sentence.household.update_refused':
        '{actor} a tenté de modifier un foyer : la demande a été refusée.',
    'audit.sentence.household.merged':
        '{actor} a fusionné des foyers ({count} personnes).',
    'audit.sentence.person.moved':
        '{actor} a déplacé une personne vers le foyer {subject}.',
    'audit.sentence.invitation_link.created':
        '{actor} a créé le lien d’invitation du foyer {subject}.',
    'audit.sentence.invitation_link.regenerated':
        '{actor} a régénéré le lien d’invitation du foyer {subject}.',
    'audit.sentence.invitation_link.revoked':
        '{actor} a révoqué le lien d’invitation du foyer {subject}.',
    'audit.sentence.invitation_link.moved':
        '{actor} a rattaché au foyer {subject} le lien d’invitation d’un foyer fusionné.',
    'audit.sentence.invitation_link.revealed':
        '{actor} a affiché le lien d’invitation du foyer {subject}.',
    'audit.sentence.qr_pdf.requested':
        '{actor} a demandé le PDF des QR codes ({count} foyers).',
    'audit.sentence.qr_pdf.downloaded':
        '{actor} a téléchargé le PDF des QR codes.',
    'audit.sentence.event.deleted':
        '{actor} a supprimé un événement ({count} réponses perdues).',
    'audit.sentence.plus_one.allowed':
        '{actor} a accordé un +1 pour {subject}.',
    'audit.sentence.plus_one.denied': '{actor} a retiré le +1 pour {subject}.',
    'audit.sentence.member.removed': '{actor} a retiré {subject} de l’équipe.',
    'audit.sentence.wedding.created_by_admin': '{actor} a créé ce mariage.',
    'audit.sentence.access_link.issued':
        '{actor} a créé un lien d’accès à ce mariage.',
    'audit.sentence.access_link.accepted':
        '{actor} a rejoint ce mariage par un lien d’accès.',
    'audit.sentence.access_link.expired':
        'Un lien d’accès à ce mariage a expiré sans être utilisé.',
    'audit.sentence.access_link.revoked':
        '{actor} a annulé un lien d’accès à ce mariage, remplacé par un nouveau.',
    'audit.sentence.access_link.auto_revoked':
        'Un lien d’accès à ce mariage a été annulé automatiquement : la personne visée a été supprimée.',
    'audit.sentence.consent.text_unpublished':
        'Une information de santé n’a pas été enregistrée : le texte de consentement n’est pas encore publié.',
    'audit.sentence.person_health.read':
        '{actor} a consulté les allergies de {person}.',
    'audit.sentence.person_health.corrected':
        '{actor} a corrigé les allergies de {person}.',
    'audit.sentence.person_health.cleared':
        '{actor} a effacé les allergies de {person}.',
    'audit.permission.guests.view': 'voir les invités',
    'audit.permission.guests.edit': 'modifier les invités',
    'audit.permission.guests.health.view': 'voir les informations de santé',
    'audit.permission.rsvp.manage': 'gérer les réponses',
    'audit.permission.events.manage': 'gérer les événements',
    'audit.permission.site.edit': 'modifier le site',
    'audit.permission.site.publish': 'publier le site',
    'audit.permission.media.manage': 'gérer les photos',
    'audit.permission.planning.view': 'voir le planning',
    'audit.permission.planning.edit': 'modifier le planning',
    'audit.permission.budget.view': 'voir le budget',
    'audit.permission.budget.edit': 'modifier le budget',
    'audit.permission.team.manage': 'gérer l’équipe',
    'audit.permission.wedding.export': 'exporter les données',
    'audit.permission.wedding.settings': 'modifier les réglages',
} as const;
