/** Textes de l'import des invités (tâche 25), chargés avec la page d'import seulement : le bouton « Importer » de la liste est dans `guests.ts`. */
export const guestsImport = {
    'guests.import.pageTitle': 'Importer des invités',
    'guests.import.title': 'Importer des invités',
    'guests.import.back': 'Retour aux invités',
    'guests.import.intro':
        'Envoyez votre liste depuis un tableur (CSV ou XLSX) ou collez-la : une personne par ligne. Vous vérifierez les colonnes avant tout ajout.',
    'guests.import.limits':
        'Jusqu’à {rows} lignes et {size} par fichier. Place restante dans ce mariage : {slots} personnes.',
    'guests.import.file.legend': 'Un fichier',
    'guests.import.file.label': 'Fichier CSV ou XLSX',
    'guests.import.file.send': 'Envoyer le fichier',
    'guests.import.or': 'ou',
    'guests.import.paste.legend': 'Un copier-coller',
    'guests.import.paste.label': 'Lignes copiées depuis votre tableur',
    'guests.import.paste.hint':
        'Copiez les cellules dans votre tableur, avec la ligne des titres de colonnes, puis collez-les ici.',
    'guests.import.paste.send': 'Vérifier le texte',
    'guests.import.sending': 'Vérification du fichier…',
    'guests.import.map.title': 'Vérifiez les colonnes',
    'guests.import.map.text':
        'Nous avons proposé une correspondance d’après les titres de colonnes. Corrigez-la si besoin : seul le prénom est obligatoire.',
    'guests.import.map.header':
        'La première ligne contient les titres de colonnes',
    'guests.import.map.none': 'Aucune colonne',
    'guests.import.map.column': 'Colonne {letter}',
    'guests.import.map.columnNamed': 'Colonne {letter} · {name}',
    'guests.import.map.household': 'Foyer',
    'guests.import.map.householdHint':
        'Les lignes qui portent le même foyer sont réunies ; sans foyer, chaque personne a le sien.',
    'guests.import.preview.title': 'Aperçu des {count} premières lignes',
    'guests.import.preview.caption': 'Aperçu des premières lignes du fichier',
    'guests.import.preview.empty':
        'Le fichier ne contient aucune ligne de données.',
    'guests.import.start': 'Importer {count} lignes',
    'guests.import.startOne': 'Importer une ligne',
    'guests.import.cancel': 'Annuler l’import',
    'guests.import.running.title': 'Import en cours…',
    'guests.import.running.text':
        'Vous pouvez quitter cette page : l’import continue en arrière-plan.',
    'guests.import.done.title': 'Import terminé',
    'guests.import.done.summary': '{people} dans {households}.',
    'guests.import.done.people': '{count} invités ajoutés',
    'guests.import.done.onePerson': 'Un invité ajouté',
    'guests.import.done.nobody': 'Aucun invité ajouté',
    'guests.import.done.households': '{count} foyers',
    'guests.import.done.oneHousehold': 'un foyer',
    'guests.import.done.noHousehold': 'aucun foyer',
    'guests.import.done.skipped': '{count} lignes n’ont pas pu être importées.',
    'guests.import.done.skippedOne': 'Une ligne n’a pas pu être importée.',
    'guests.import.done.list': 'Voir les invités',
    'guests.import.done.again': 'Importer un autre fichier',
    'guests.import.problems.title': 'Lignes non importées',
    'guests.import.problems.caption':
        'Lignes du tableur qui n’ont pas été importées',
    'guests.import.problems.row': 'Ligne',
    'guests.import.problems.reason': 'Raison',
    'guests.import.problems.more': 'Seules les premières lignes sont listées.',
    'guests.import.problem.first_name_missing': 'Prénom manquant.',
    'guests.import.problem.too_long': 'Un texte est trop long.',
    'guests.import.problem.unsafe_cell':
        'Une cellule commence par =, +, - ou @ : elle pourrait s’exécuter comme une formule.',
    'guests.import.problem.email_invalid': 'Adresse e-mail invalide.',
    'guests.import.problem.phone_invalid': 'Numéro de téléphone invalide.',
    'guests.import.problem.kind_invalid':
        'Type inconnu : écrivez adulte ou enfant.',
    'guests.import.problem.household_full':
        'Ce foyer a déjà le nombre maximal de personnes.',
    'guests.import.failed.title': 'L’import n’a rien ajouté',
    'guests.import.failed.limit_reached':
        'Ce mariage ne peut pas dépasser le nombre maximal d’invités : rien n’a été ajouté.',
    'guests.import.failed.unexpected':
        'Une erreur est survenue : rien n’a été ajouté. Réessayez dans un instant.',
    'guests.import.failed.file':
        'Le fichier n’a pas pu être relu : rien n’a été ajouté.',
    'guests.import.kind.hint': 'Adulte ou enfant ; vide = adulte.',
} as const;
