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
- Ports liés à `127.0.0.1` : API S3 `8333`, console d'administration `12535` (sans mot de passe, donc jamais exposée hors de l'hôte). Volume `s3-data`.
- Lancé avec `-master.telemetry=false -webdav=false -s3.port.iceberg=0 -s3.port.lance=0` : **la télémétrie SeaweedFS est active par défaut** (la veille la croyait désactivée) ; elle n'émet qu'au-delà de 10 Gio stockés, mais elle est coupée explicitement.
- Accès uniquement par le disque Flysystem `s3` : `AWS_ENDPOINT=http://s3:8333`, path-style, région en variable d'environnement. Région d'Infomaniak : `dc3-a` d'après un guide tiers (Mountain Duck), **à confirmer en JD** ; SeaweedFS accepte n'importe quelle région.
- Checksums du SDK AWS : `request_checksum_calculation` et `response_checksum_validation` valent `when_required` (variables `AWS_REQUEST_CHECKSUM_CALCULATION` et `AWS_RESPONSE_CHECKSUM_VALIDATION`). Les SDK récents ajoutent des checksums à chaque requête, ce que des S3 tiers rejettent parfois. SeaweedFS 4.56 accepte les deux modes (test passé avec `when_supported` et `when_required`) : le choix est donc **une précaution pour Infomaniak**, pas une nécessité locale ; à valider par le test de contrat.

## Résultats du test de validation (SeaweedFS 4.56, AWS SDK PHP 3.411.1, Flysystem 3.35.3)

`tests/Feature/Storage/S3StorageTest.php`, 9 tests, 24 assertions, tous verts, sautés si le S3 est injoignable.

| Point                                                                                                               | Résultat                                                                              |
| ------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| Écriture, lecture, `exists`, copie, suppression en lot (`DeleteObjects`)                                            | OK                                                                                    |
| URL présignée GET, téléchargée en HTTP réel ; signature altérée refusée (403)                                       | OK                                                                                    |
| URL présignée PUT, envoyée en HTTP réel                                                                             | OK                                                                                    |
| Multipart explicite (12 Mo, parts de 5 Mo) et `writeStream` de 17 Mo (seuil Flysystem), empreinte SHA-256 identique | OK                                                                                    |
| Bucket privé : GET d'un objet et listing anonymes refusés                                                           | OK (403)                                                                              |
| CORS préflight `OPTIONS` sur une URL présignée                                                                      | OK (origines `*` par défaut : à restreindre si l'upload direct navigateur est retenu) |
| Versioning (bucket temporaire : 2 versions, marqueur de suppression)                                                | OK                                                                                    |
| Checksums `when_supported` et `when_required` ; régions `us-east-1` et `dc3-a`                                      | OK dans tous les cas                                                                  |

Mesures (arm64, Docker Desktop) :

- RAM : environ 70 Mo juste après un démarrage à vide, 150-160 Mo après redémarrage avec des données, **environ 420-500 Mo après une rafale de tests multipart** (Go ne rend pas la mémoire tout de suite). Postgres : 54 Mo ; Mailpit : 22 Mo.
- Démarrage : S3 répond en 3 à 4 s ; sain pour Compose (`/healthz`) en moins de 10 s.
- Image : 785 Mo décompressée (arm64), environ 300 Mo compressée ; remplace une image MinIO compilée de 255 Mo et un build Go.
- Connexions sortantes : télémétrie par défaut observée dans le journal (« Reporting anonymous cluster statistics… ») puis coupée avec `-master.telemetry=false`, message absent. Table des sockets du conteneur (`/proc/net/tcp`) relevée après les tests : uniquement des adresses du réseau Docker, aucune adresse publique. Pas de pare-feu sortant : l'absence d'envoi repose sur ces constats et sur le drapeau.

## Conséquences

- (+) Licence Apache-2.0, projet maintenu, image officielle épinglée, console web, plus de binaire compilé maison ni de conteneur d'initialisation (`minio-init` et l'image aws-cli sortent de la pile).
- (+) Le test de contrat est un test Pest ordinaire : il tourne dans `make test`/`make test-pg` et sera branché sur un service de la CI en tâche 6 ; dans le CI GitHub actuel (SQLite, sans S3) il est sauté.
- (-) Le comportement local reste différent de celui d'Infomaniak (Swift et S3 sur Ceph) : le local ne prouve pas que la prod accepte les mêmes requêtes.
- (-) Plus lourd que MinIO en RAM (plusieurs composants internes dans un processus).
- (-) Les URL présignées portent l'hôte de `AWS_ENDPOINT` (`s3:8333`, joignable depuis les conteneurs seulement). Si un navigateur doit les utiliser (upload direct), prévoir un second client ou point d'accès public (`localhost:8333` en local) à la tâche concernée.
- (-) Les données de dev du volume MinIO (vide d'objets) sont abandonnées ; le volume `app-mariage_minio-data` et l'image `app-mariage-minio` sont supprimés.
- Revoir la décision (bascule RustFS) si un test de contrat futur échoue ou si SeaweedFS change sa gestion de la télémétrie.

## Test de contrat à venir (avant JD, avec l'accord d'Alex)

Rejouer `S3StorageTest` contre un **bucket Infomaniak jetable** (`AWS_ENDPOINT`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, clés EC2 générées par OpenStack, path-style) : confirme la région, les checksums, les URL présignées, le multipart et le versioning chez le vrai fournisseur. Rien n'est créé chez Infomaniak avant l'accord explicite d'Alex (ressource potentiellement payante, vérifications V1-V7).
