# ADR 006 : Stockage S3 local et CI, SeaweedFS en remplacement de MinIO

- Statut : accepté (décision d'Alex du 2026-12-03)
- Date : 2026-12-03
- Source : `veille-stockage-s3-local.md` (vault), tâche chore/s3-local

## Contexte

La prod utilisera l'Object Storage S3 d'Infomaniak (bucket privé, URL signées, versioning). Le local et la CI doivent imiter ce S3, sans le remplacer. MinIO Community n'a plus d'images officielles (dépôts Docker Hub retirés, dépôt GitHub archivé) ni de correctifs : l'ADR 001 prévoyait « MinIO en local », et la tâche 4 le compilait depuis les sources (`docker/minio/Dockerfile`, version figée d'octobre 2025). Contraintes : aucune donnée invité ne sort de Suisse et de l'UE (C), bucket privé et URL signées (S14, S16).

## Options

SeaweedFS, RustFS, Silo (fork MinIO, AGPL), Garage (AGPL, pas de versioning), Zenko CloudServer, LocalStack (jeton obligatoire, télémétrie), rester sur MinIO figé compilé (sans correctifs de sécurité). Tableau complet dans la veille.

## Décision

**SeaweedFS** (`weed mini`) en local, service Compose `s3`. **RustFS** reste le repli (non nécessaire : aucun point bloquant au test).

- Image officielle `chrislusf/seaweedfs:4.56@sha256:01e431db…` (tag et digest, dernière version stable au 2026-12-03) ; mise à jour par Renovate (S18).
- Buckets `app-mariage-local` et `app-mariage-local-test` créés au démarrage (variable `S3_BUCKET`), privés. Le bucket `-test` est celui de `make test` et `make test-pg`.
- Ports liés à `127.0.0.1` : API S3 `8333`, console d'administration `12535`. Volume `s3-data`.
- **Console sans mot de passe ni CSRF** : elle répond à tout le monde sur l'hôte (`/api/s3/buckets`, `/object-store/users`) et sa page expose un jeton CSRF vide ; une page web visitée dans le navigateur peut donc envoyer des requêtes d'écriture vers `http://127.0.0.1:12535` (le CORS n'en bloque que la lecture). Acceptable uniquement en local, sur un poste mono-utilisateur, avec des données fictives. À ne jamais exposer, ni utiliser pour de vraies données sans `-admin.password` et un réseau fermé.
- Le processus `weed` tourne déjà sous l'utilisateur `seaweed` (uid 1000) : l'entrypoint démarre en root seulement pour `chown /data`, puis `su-exec`. Forcer `user:` dans Compose casserait ce `chown` sur un volume neuf, pour un gain nul. Pas de pare-feu sortant : le drapeau de télémétrie est la seule barrière (un réseau `internal: true` interdit `ports:`; option : proxy sur deux réseaux, à envisager avant toute donnée réelle).
- Lancé avec `-master.telemetry=false -webdav=false -s3.port.iceberg=0 -s3.port.lance=0` : **la télémétrie SeaweedFS est active par défaut** (la veille la croyait désactivée) ; le journal de démarrage affiche « Reporting anonymous cluster statistics to https://telemetry.seaweedfs.com/api/collect every 24h0m0s once 10 GiB are stored, use -telemetry=false to opt out » (ligne observée, non vérifiée dans le code) ; elle est coupée explicitement.
- Accès uniquement par le disque Flysystem `s3` : `AWS_ENDPOINT=http://s3:8333`, path-style, région en variable d'environnement. Région d'Infomaniak : `dc3-a` d'après un guide tiers (Mountain Duck), **à confirmer en JD** ; SeaweedFS accepte n'importe quelle région.
- Checksums du SDK AWS : `request_checksum_calculation` et `response_checksum_validation` valent `when_required` (variables `AWS_REQUEST_CHECKSUM_CALCULATION` et `AWS_RESPONSE_CHECKSUM_VALIDATION`). Les SDK récents ajoutent des checksums à chaque requête, ce que des S3 tiers rejettent parfois. SeaweedFS 4.56 accepte les deux modes (test passé avec `when_supported` et `when_required`) : le choix est donc **une précaution pour Infomaniak**, pas une nécessité locale ; à valider par le test de contrat.

## Résultats du test de validation (SeaweedFS 4.56, AWS SDK PHP 3.411.1, Flysystem 3.35.3)

`tests/Feature/Storage/S3StorageTest.php`, 10 tests, 30 assertions, tous verts, sautés si le S3 est injoignable **sauf si `S3_REQUIRED=true`** (posé par `make test`, `make test-pg` et la CI GitHub) : le test échoue alors au lieu de sauter. Garde-fou : le test **échoue** (sans rien écrire) si `AWS_BUCKET` ne finit pas par `-test` ; `S3_REQUIRE_VERSIONING=true` (posé par `make test` et `make test-pg`) transforme un versioning impossible en échec au lieu d'un saut.

| Point                                                                                                                                            | Résultat                                                                                                                                                                                                                                                 |
| ------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Écriture, lecture, `exists`, copie, suppression en lot (`DeleteObjects`)                                                                         | OK                                                                                                                                                                                                                                                       |
| URL présignée GET, téléchargée en HTTP réel ; signature altérée refusée ; URL d'une seconde refusée (403) après 3 s                              | OK                                                                                                                                                                                                                                                       |
| URL présignée PUT, envoyée en HTTP réel                                                                                                          | OK                                                                                                                                                                                                                                                       |
| Multipart explicite (12 Mo, parts de 5 Mo) et `writeStream` de 17 Mo (seuil Flysystem à 16 Mo), SHA-256 identique, ETag `…-N` avec N ≥ 2 vérifié | OK                                                                                                                                                                                                                                                       |
| Bucket privé : GET d'un objet et listing anonymes refusés                                                                                        | OK (403)                                                                                                                                                                                                                                                 |
| CORS préflight `OPTIONS` sur une URL présignée                                                                                                   | Répond, mais SeaweedFS **reflète n'importe quelle `Origin`** avec `Access-Control-Allow-Credentials: true`. Sans effet ici (les objets exigent une signature) ; **à restreindre explicitement sur Infomaniak et dans tout environnement non local** (S4) |
| Versioning (bucket temporaire : 2 versions, marqueur de suppression)                                                                             | OK                                                                                                                                                                                                                                                       |
| Checksums `when_supported` et `when_required` ; régions `us-east-1` et `dc3-a`                                                                   | OK dans tous les cas                                                                                                                                                                                                                                     |

Mesures (arm64, Docker Desktop) :

- RAM : environ 70 Mo juste après un démarrage à vide, 150-160 Mo après redémarrage avec des données, **environ 420-500 Mo après une rafale de tests multipart** (Go ne rend pas la mémoire tout de suite). Postgres : 54 Mo ; Mailpit : 22 Mo.
- Démarrage : S3 répond en 3 à 4 s ; sain pour Compose (`/healthz`) en moins de 10 s.
- Image : 785 Mo décompressée (arm64), environ 300 Mo compressée ; remplace une image MinIO compilée de 255 Mo et un build Go.
- Connexions sortantes : télémétrie par défaut observée dans le journal (« Reporting anonymous cluster statistics… ») puis coupée avec `-master.telemetry=false`, message absent. Table des sockets du conteneur (`/proc/net/tcp`) relevée après les tests : uniquement des adresses du réseau Docker, aucune adresse publique. Pas de pare-feu sortant : l'absence d'envoi repose sur ces constats et sur le drapeau.

## Conséquences

- (+) Licence Apache-2.0, projet maintenu, image officielle épinglée, console web, plus de binaire compilé maison ni de conteneur d'initialisation (`minio-init` et l'image aws-cli sortent de la pile).
- (+) Le test de contrat est un test Pest ordinaire : il tourne dans `make test`/`make test-pg`. Dans la CI GitHub (job `tests`) il est **requis** : la CI démarre les services `postgres` et `s3` de `compose.yaml` (mêmes images et digests que le local), avec le bucket `app-mariage-local-test`, `S3_REQUIRED=true` et `S3_REQUIRE_VERSIONING=true`. Un S3 absent ou un test sauté ne passe plus au vert.
- **Fait en tâche 6** : service SeaweedFS dans la CI (via `compose.yaml`, bucket `…-test`) et variable `S3_REQUIRED` (échec au lieu de saut, lue dans le `beforeEach` du test), avec `S3_REQUIRE_VERSIONING=true`.
- (-) Le comportement local reste différent de celui d'Infomaniak (Swift et S3 sur Ceph) : le local ne prouve pas que la prod accepte les mêmes requêtes.
- (-) Plus lourd que MinIO en RAM (plusieurs composants internes dans un processus).
- (-) Les URL présignées portent l'hôte de `AWS_ENDPOINT` (`s3:8333`, joignable depuis les conteneurs seulement). Si un navigateur doit les utiliser (upload direct), prévoir un second client ou point d'accès public (`localhost:8333` en local) à la tâche concernée.
- (-) Les données de dev du volume MinIO (vide d'objets) sont abandonnées ; le volume `app-mariage_minio-data` et l'image `app-mariage-minio` sont supprimés.
- Revoir la décision (bascule RustFS) si un test de contrat futur échoue ou si SeaweedFS change sa gestion de la télémétrie.

## Test de contrat à venir (avant JD, avec l'accord d'Alex)

Rejouer `S3StorageTest` contre un **bucket Infomaniak jetable** dont le nom finit par `-test` (`AWS_ENDPOINT`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, clés EC2 générées par OpenStack, path-style). Il doit comparer avec SeaweedFS :

- la **région** réellement acceptée (`dc3-a` ou `dc4-a`) et le style d'adressage ;
- les **checksums** : `when_required` accepté ? `when_supported` refusé ou accepté ?
- les **URL présignées** GET et PUT (hôte, en-têtes signés, expiration à 1 s refusée) ;
- le **multipart** : ETag `…-N`, taille minimale des parts, SHA-256 identique ;
- le **CORS réel** : réponse au préflight, origines reflétées ou listées, `Allow-Credentials`, et configuration à poser côté Infomaniak ;
- le **versioning** : activable ? versions, marqueurs de suppression, nettoyage par `VersionId` (avec `S3_REQUIRE_VERSIONING=true`) ;
- le **bucket privé** : GET et listing anonymes refusés, codes retournés (401/403) ;
- `DeleteObjects` par lot, `CopyObject`, et l'absence de résidu après la suite. Rien n'est créé chez Infomaniak avant l'accord explicite d'Alex (ressource potentiellement payante, vérifications V1-V7).
