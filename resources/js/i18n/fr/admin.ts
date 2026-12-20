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
    'admin.totp.code': 'Code à 6 chiffres',
    'admin.totp.processing': 'Vérification…',
    'admin.totp.challenge.head': 'Code à deux étapes',
    'admin.totp.challenge.title': 'Code à deux étapes',
    'admin.totp.challenge.intro':
        'Saisissez le code à 6 chiffres affiché par votre application d’authentification. Il est demandé à chaque connexion à la console.',
    'admin.totp.challenge.submit': 'Valider',
    'admin.totp.setup.head': 'Activer le code à deux étapes',
    'admin.totp.setup.title': 'Activez le code à deux étapes',
    'admin.totp.setup.intro':
        'La console est fermée tant que le code à deux étapes n’est pas activé. Cela ne se désactive pas depuis le back-office.',
    'admin.totp.setup.step1':
        'Scannez ce QR avec une application d’authentification.',
    'admin.totp.setup.step2':
        'Saisissez le code à 6 chiffres qu’elle affiche pour confirmer.',
    'admin.totp.setup.qrAlt':
        'QR à scanner avec votre application d’authentification',
    'admin.totp.setup.manual':
        'Le QR ne se lit pas ? Saisissez cette clé dans l’application :',
    'admin.totp.setup.submit': 'Activer et entrer',
    'admin.logout': 'Se déconnecter',
    'admin.nav.label': 'Console',
    'admin.nav.home': 'Accueil',
    'admin.nav.weddings': 'Mariages',
    'admin.weddings.title': 'Mariages',
    'admin.weddings.intro':
        'Tous les mariages de la plateforme, par prénoms du couple et date. Chaque consultation de cette liste est journalisée.',
    'admin.weddings.dateUndefined': 'À définir',
    'admin.weddings.empty': 'Aucun mariage pour l’instant.',
    'admin.weddings.new': 'Nouveau mariage',
    'admin.wedding.back': '← Tous les mariages',
    'admin.wedding.date': 'Date du mariage',
    'admin.wedding.site': 'Adresse du site',
    'admin.wedding.link.title': 'Lien d’accès des mariés',
    'admin.wedding.link.intro':
        'Génère un lien à usage unique, valable 7 jours, pour que les mariés rejoignent leur mariage. Un nouveau lien annule le précédent. Chaque génération est journalisée.',
    'admin.wedding.link.generate': 'Générer le lien des mariés',
    'admin.wedding.link.processing': 'Génération…',
    'admin.wedding.link.once':
        'Copiez ce lien maintenant : il ne sera plus affiché.',
    'admin.wedding.link.label': 'Lien des mariés',
    'admin.wedding.link.copy': 'Copier le lien',
    'admin.wedding.link.copied': 'Lien copié.',
    'admin.wedding.link.failed': 'Le lien n’a pas pu être généré. Réessayez.',
    'admin.wedding.link.expires': 'Valable jusqu’au {date}.',
    'admin.weddingForm.head': 'Nouveau mariage',
    'admin.weddingForm.title': 'Nouveau mariage',
    'admin.weddingForm.intro':
        'Créez le site d’un couple : ses prénoms, la date de la fête (ou « à définir ») et l’adresse de son site. La création est journalisée.',
    'admin.weddingForm.partnerOne': 'Premier prénom',
    'admin.weddingForm.partnerTwo': 'Second prénom',
    'admin.weddingForm.date': 'Date du mariage',
    'admin.weddingForm.dateUndefined': 'Date à définir',
    'admin.weddingForm.slug': 'Adresse du site',
    'admin.weddingForm.slugHint':
        'Lettres minuscules, chiffres et tirets (par exemple lea-et-marc).',
    'admin.weddingForm.submit': 'Créer le mariage',
    'admin.weddingForm.processing': 'Création…',
    'admin.weddingForm.cancel': 'Annuler',
} as const;
