# ADR 007 : Pas de RLS PostgreSQL en phase 1

- Statut : accepté
- Date : 2026-12-03
- Source : `securite.md` (S5, S7, arbitrage « RLS PostgreSQL ? »), tâches 14, 15 et 16 de `taches-J0.md`

## Contexte

L'isolation entre mariages repose aujourd'hui sur le code : scope global `wedding_id` fail-closed (`WeddingScope`), contexte `scoped` réinitialisé par requête et par job (ADR 002, tâches 14 et 15), et, depuis la tâche 16, des protections à l'exécution (`WeddingBuilder`, `WeddingQueryBuilder`, contrôles du trait `BelongsToWedding`) doublées de tests d'architecture et de tests de rejeu A vers B.

Le row-level security (RLS) de PostgreSQL ajouterait une seconde barrière dans la base : une politique `wedding_id = current_setting('app.wedding_id')` sur chaque table métier, qui s'appliquerait même si le code oubliait le scope.

## Décision

**Pas de RLS en phase 1.** L'isolation reste applicative, avec les protections ci-dessus. Raisons :

- **Mode worker** : Octane/FrankenPHP garde des connexions persistantes entre requêtes. Un `SET app.wedding_id` oublié ou mal réinitialisé laisse le mariage précédent actif sur la connexion suivante : la panne de RLS la plus probable serait justement une fuite entre mariages, du même type que celles qu'on cherche à éviter (S6). Un `SET LOCAL` dans une transaction par requête est possible, mais impose une transaction autour de chaque requête et de chaque job.
- **Rôles** : le rôle qui possède les tables contourne les politiques, sauf `FORCE ROW LEVEL SECURITY`. Il faudrait deux rôles (migrations, exécution), et un chemin de contournement audité pour les jobs d'administration, les purges et l'import (S11, C).
- **Risque accepté** : phase 1 = mariages d'amis, sans paiement ni visages. Le scope fail-closed, les protections à l'exécution et les tests d'isolation A/B (helper `TenantAB`, obligatoire pour toute PR marquée security) couvrent ce niveau de risque.
- **Coût de test** : chaque test et chaque seeder devraient poser la variable de session ; SQLite (tests rapides) n'a pas de RLS.

## Condition de réévaluation

La réévaluation est **obligatoire avant le premier de ces événements** :

1. l'ouverture de **l'inscription libre** (des mariages créés par des inconnus, sans lien de confiance avec l'équipe) ;
2. l'arrivée de la **phase 3** (reconnaissance de visages, argent, données biométriques ou financières).

Elle est aussi déclenchée par : une fuite entre mariages constatée, un contournement du scope trouvé en relecture ou en audit **qui n'était refusé ni par une protection à l'exécution ni par un test d'architecture** (un contournement déjà refusé par l'un des deux n'est pas un déclencheur), ou l'ouverture d'une API publique ou tierce qui lirait la base hors du code applicatif.

Contenu attendu de la réévaluation : prototype sur une table (rôle d'exécution non propriétaire, `FORCE ROW LEVEL SECURITY`, `SET LOCAL` dans un middleware de requête et de job), test d'isolation A/B sur PostgreSQL, mesure du coût (transactions, plan de requête), et décision d'un nouvel ADR.

## Conséquences

- Aucune politique RLS ni rôle séparé n'est créé ; `DB_USERNAME` reste un seul rôle en local et en CI.
- Toute lecture ou écriture qui échappe au code applicatif (`DB::`, SQL brut, console SQL, migration de données) n'est pas bornée par la base : elles sont interdites hors liste blanche par `tests/Arch/TenantBypassTest.php`, et les migrations (DDL, hors requête) sont les seules à ne pas être lues par ce test.
- Un pivot de mariage (table de liaison avec `wedding_id`) doit porter une **clé étrangère composite** `(wedding_id, x_id)` vers chaque table liée : sans elle, rien en base n'empêche d'attacher l'id d'un autre mariage (le code vérifie le `wedding_id` du pivot, pas celui de la cible).
- La liste blanche explicite du test d'architecture est la liste des endroits à revoir lors de la réévaluation.
