# ADR 004 : Hébergement Infomaniak, VM + Docker Compose, déploiement en JD

- Statut : accepté
- Date : 2026-12-02
- Source : `infra.md` (vault)

## Contexte

Données en Suisse (santé : allergies), budget d'environ CHF 45/mois en phase 1, exploitation solo. Les vérifications du compte Infomaniak (V1-V7) ne sont pas faites.

## Décision

- **Infomaniak Public Cloud (OpenStack)** : 2 VM (prod ; recette + ops) avec **Docker Compose**, Object Storage S3 privé, Swiss Backup (projet distinct), DNS Infomaniak. Pas de Kubernetes, pas de PaaS.
- **Une seule image** pour `app`, `worker` et `ssr`, identique en local et en prod (Dockerfile unique, cibles dev/prod).
- **PostgreSQL 19 en conteneur (voir ADR 001)** sur la VM de prod (volume dédié) ; bascule vers un service managé possible sans changer l'app.
- TLS wildcard Let's Encrypt en DNS-01 pour 2 domaines (back-office, invités).
- CI/CD GitHub Actions, images sur GHCR privé ; recette automatique, prod sur approbation.
- **Déploiement reporté en jalon JD**, juste avant le go-live (tâche 52). J0 et J1 tournent en local dans les conditions de prod (worker, SSR, 2 domaines `*.localhost` en HTTPS). Rien ne dépend d'Infomaniak ni d'un domaine acheté avant JD.

## Conséquences

- Pas de verrou fournisseur : l'image tourne partout.
- Risque : le comportement réel chez Infomaniak (DNS-01, réseau, S3, SMTP) n'est testé qu'en JD ; atténué par l'image identique et le HTTPS local.
- Postgres sur VM unique : RPO 24 h, acceptable si la restauration est testée avant le premier vrai mariage (tâche 50).
