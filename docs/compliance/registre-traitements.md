# Registre des traitements

Premières entrées, posées par la tâche 55b2a. La tâche 44a complète ce registre (autres traitements, sous-traitants, procédure de fuite).

## Préférences personnelles d'un compte dans un mariage

| Donnée                       | Où                  | Finalité                                                          | Qui la voit                                    | Conservation                                                                                 |
| ---------------------------- | ------------------- | ----------------------------------------------------------------- | ---------------------------------------------- | -------------------------------------------------------------------------------------------- |
| `memberships.pinned_at`      | table `memberships` | Épingler un mariage dans la liste du compte et en donner l'ordre. | Le compte lui-même, dans sa liste de mariages. | Celle de l'appartenance : supprimée avec elle (retrait de l'équipe, suppression du mariage). |
| `memberships.last_opened_at` | table `memberships` | Retrouver les mariages ouverts récemment (récents du compte).     | Le compte lui-même, dans sa liste de mariages. | Celle de l'appartenance : supprimée avec elle.                                               |

Ce sont des données d'activité nominatives, posées sur une ligne lisible par tout code du contexte du mariage (relecture sécurité 18e). Règles :

- La page équipe et la console d'administration ne les exposent jamais, ni sous la forme « dernière visite de X ».
- Elles ne sortent que vers le compte concerné (props partagées `weddings`, `pinRank` et `recentRank`).
- Elles n'entrent dans aucun journal d'audit.
