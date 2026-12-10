# Domaines

Un dossier par domaine : `app/Domains/<Domaine>/{Public,Internal}` (ADR 002). Règles et exemple : `CLAUDE.md`, section « Frontières de domaines ». Le test `tests/Arch/DomainBoundariesTest.php` couvre tout dossier créé ici, sans liste à tenir.

Un domaine n'a de dossier que lorsqu'il reçoit son premier code (pas de dossier vide). Cette liste est la carte des domaines prévus :

| Domaine      | Rôle                                                                        | Dossier                                             |
| ------------ | --------------------------------------------------------------------------- | --------------------------------------------------- |
| `Core`       | noyau : Weddings, People, Events ; ouvert à tous, ne dépend d'aucun domaine | présent (`Wedding`, `Person`, `Household`, `Event`) |
| `Access`     | comptes, groupes, permissions, jetons d'invitation                          | présent (appartenances, permissions)                |
| `Guests`     | invités, foyers, RSVP (sous-ensemble `Rsvp`)                                | présent (liste 24a, foyers 24b, import 25)          |
| `Site`       | site invité, blocs, publication                                             | présent (brouillon des pages, tâche 36)             |
| `Planning`   | tâches, budget, prestataires                                                | à venir                                             |
| `Search`     | recherche et ⌘K                                                             | à venir                                             |
| `Export`     | exports et PDF des QR                                                       | présent (PDF des QR, tâche 29)                      |
| `Home`       | Accueil d'un mariage : compose les faits des autres domaines (Public)       | présent (Accueil, tâche 18f)                        |
| `Compliance` | durées de conservation, purges, journal d'audit                             | présent (rétention, journal d'audit)                |

- `Public` : Actions, Queries, Events, DTO (`Data`) : seule surface utilisable par un autre domaine, un contrôleur, un job ou une commande.
- `Internal` : modèles, Policies, détails : jamais référencés hors du domaine.

Choix assumés :

- `Core` est ouvert : tout domaine peut utiliser tout `Core` (`Internal` compris), le test ne le restreint pas. En contrepartie `Core` ne dépend d'aucun domaine. À revoir si `Core` grossit.
- Les durées de `Compliance` reprennent `securite.md` (à valider) ; la tâche 46 branchera les purges.
