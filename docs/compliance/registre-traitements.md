# Registre des traitements

Registre au sens de l'art. 12 nLPD et de l'art. 30 RGPD. Il est tenu à jour à chaque nouvelle donnée personnelle ou nouveau prestataire. La procédure en cas de fuite est dans [procedure-fuite.md](procedure-fuite.md).

## Responsable, rôles et contact

| Point                                                          | Valeur                                                                                                                                                              |
| -------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Éditeur de la plateforme                                       | Alexandre Mottier (personne physique, Suisse). Coordonnées de contact : à renseigner avant l'ouverture aux mariages d'amis (tâche 45).                              |
| Rôle pour les données des invités                              | Les mariés (le mariage) sont responsables du traitement ; la plateforme est sous-traitante (securite.md, C1). Pour le mariage d'Alex, les deux rôles se confondent. |
| Rôle pour les comptes (e-mail, mot de passe, authentification) | La plateforme est responsable du traitement.                                                                                                                        |
| Conseiller à la protection des données                         | Aucun désigné (non obligatoire à cette échelle).                                                                                                                    |

## Catégories de personnes concernées

- Les titulaires de compte : mariés et membres de l'équipe d'un mariage, administrateurs de la plateforme.
- Les invités et leurs foyers, y compris les enfants et les accompagnants (+1), saisis par les mariés ou par un répondant du foyer.
- Les prestataires du mariage saisis par les mariés (fournisseurs, payeurs) : noms et contacts professionnels.

## Traitements

| Traitement                                                               | Données                                                                  | Catégorie de personnes | Finalité                               | Base                                                                  | Conservation (`config/compliance.php`)                                                                                                                    |
| ------------------------------------------------------------------------ | ------------------------------------------------------------------------ | ---------------------- | -------------------------------------- | --------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Comptes et authentification                                              | Nom, e-mail, mot de passe haché, passkeys, secret TOTP chiffré, sessions | Titulaires de compte   | Se connecter et administrer un mariage | Contrat                                                               | Jusqu'à la suppression du compte                                                                                                                          |
| Liste des invités (`people`, `households`, `groups`)                     | Noms, adresses, e-mail, téléphone, âge ou statut enfant, accompagnant    | Invités                | Organiser le mariage                   | Intérêt du responsable (les mariés) ; consentement pour le site       | `guest_data` : 12 mois après la date du mariage, puis archive anonymisée. Personnes supprimées (`deleted_people`) : purgées 30 jours après la suppression |
| Réponses (`attendances`, `rsvp_submissions`)                             | Présence par événement, messages                                         | Invités                | Recueillir les réponses                | Consentement de l'invité                                              | `guest_data`                                                                                                                                              |
| Santé : allergies et régimes (`person_health`, chiffrés)                 | Allergies et régimes (texte chiffré)                                     | Invités                | Préparer les repas                     | Consentement explicite, texte versionné (`consent_texts`, `consents`) | `allergies` : 30 jours après la date du mariage                                                                                                           |
| Consentements (`consents`)                                               | Personne, version du texte de consentement, date                         | Invités                | Prouver le consentement                | Obligation légale                                                     | Avec la personne                                                                                                                                          |
| Liens d'accès et invitations (`invitation_links`, `account_invitations`) | Jetons (hachés), foyer, état                                             | Invités, membres       | Donner accès au site et à l'équipe     | Contrat                                                               | Jusqu'à révocation ou suppression du mariage                                                                                                              |
| Journaux d'accès (`access_logs`)                                         | Foyer, type d'accès, agent, date (aucune adresse IP)                     | Invités                | Sécurité, détection d'abus             | Intérêt légitime                                                      | `access_logs` : 90 jours                                                                                                                                  |
| Journal d'audit (`audit_events`, `platform_audit_events`)                | Acteur, action, cible, métadonnées sans valeur de santé                  | Titulaires de compte   | Traçabilité des actions sensibles      | Intérêt légitime                                                      | Selon la politique des journaux (tâche 46)                                                                                                                |
| Exports (`guest_imports`, `qr_pdf_exports`, export des données)          | Copie de données listées ci-dessus                                       | Invités                | Droit d'accès, impression des QR       | Obligation légale, contrat                                            | `exports` : 48 heures                                                                                                                                     |
| Site du mariage (`site_pages`, `events`, `weddings`)                     | Textes, dates, lieu publiés par les mariés                               | Mariés, invités        | Informer les invités                   | Contrat                                                               | Avec le mariage                                                                                                                                           |
| Sauvegardes                                                              | Copie chiffrée de la base                                                | Toutes                 | Reprise après incident                 | Intérêt légitime                                                      | 30 jours ; une donnée déjà purgée peut survivre 30 jours en sauvegarde                                                                                    |

Aucun suivi publicitaire ni outil d'analyse tiers. Polices auto-hébergées, pas de carte intégrée (lien seulement) : aucune adresse IP d'invité n'est transmise à un tiers.

## Destinataires et sous-traitants

| Prestataire                                                        | Rôle                                                     | Données                                                                                  | Lieu       | Garanties                                                             |
| ------------------------------------------------------------------ | -------------------------------------------------------- | ---------------------------------------------------------------------------------------- | ---------- | --------------------------------------------------------------------- |
| Infomaniak Network SA                                              | Hébergement des VM, stockage S3, Swiss Backup, DNS, SMTP | Toutes les données de la plateforme (la santé est chiffrée par une clé hors sauvegardes) | Suisse     | Contrat d'hébergement ; contrat de sous-traitance à signer (tâche 45) |
| GitHub, Inc. (GitHub Actions, GHCR)                                | Code source, intégration continue, images                | Aucune donnée personnelle d'invité ; jeux de test fictifs                                | États-Unis | Aucune donnée personnelle ne doit y figurer (gitleaks en CI)          |
| Suivi d'erreurs et supervision (GlitchTip ou Bugsink, Uptime Kuma) | Auto-hébergés sur la VM ops                              | Traces d'erreur nettoyées des corps de requête                                           | Suisse     | Aucun sous-traitant supplémentaire                                    |

Aucun autre destinataire. Les mariés voient les données de leur mariage ; l'équipe selon ses permissions ; les données de santé ne sont lisibles que par les personnes qui en ont la permission.

## Transferts à l'étranger

Aucun pour les données des invités et des comptes : tout est hébergé en Suisse. GitHub (États-Unis) ne reçoit que du code. Tout nouveau prestataire hors Suisse exige une mise à jour de ce registre avant sa mise en service.

## Mesures de sécurité

- Isolation des mariages : `wedding_id` sur toute table métier, portée globale, tests d'isolation A/B.
- Santé : chiffrement applicatif par une clé distincte d'`APP_KEY`, hors image et hors sauvegardes (sante-chiffrement.md) ; accès limité aux permissions dédiées.
- Jetons d'accès : stockés hachés, révocables, vérifiés à chaque requête ; cookies host-only, `Secure`, `HttpOnly`.
- Authentification : limite de débit, TOTP et passkeys ; TOTP pour l'administration de la plateforme.
- Réseau et secrets : TLS partout, secrets dans l'environnement (fichier `0600`), gitleaks en CI, `APP_DEBUG=false` en production.
- Sauvegardes : `pg_dump` chiffré (age) chaque nuit vers un compte Swiss Backup distinct, rétention 30 jours.
- Conservation : purges planifiées selon `config/compliance.php`.
- Journal d'audit des actions sensibles, sans valeur de santé.

## Préférences personnelles d'un compte dans un mariage

| Donnée                       | Où                  | Finalité                                                          | Qui la voit                                    | Conservation                                                                                 |
| ---------------------------- | ------------------- | ----------------------------------------------------------------- | ---------------------------------------------- | -------------------------------------------------------------------------------------------- |
| `memberships.pinned_at`      | table `memberships` | Épingler un mariage dans la liste du compte et en donner l'ordre. | Le compte lui-même, dans sa liste de mariages. | Celle de l'appartenance : supprimée avec elle (retrait de l'équipe, suppression du mariage). |
| `memberships.last_opened_at` | table `memberships` | Retrouver les mariages ouverts récemment (récents du compte).     | Le compte lui-même, dans sa liste de mariages. | Celle de l'appartenance : supprimée avec elle.                                               |

Ce sont des données d'activité nominatives, posées sur une ligne lisible par tout code du contexte du mariage (relecture sécurité 18e). Règles :

- La page équipe et la console d'administration ne les exposent jamais, ni sous la forme « dernière visite de X ».
- Elles ne sortent que vers le compte concerné (props partagées `weddings`, `pinRank` et `recentRank`).
- Elles n'entrent dans aucun journal d'audit.
