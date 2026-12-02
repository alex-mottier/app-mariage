# App mariage

Voir `CLAUDE.md` (règles, commandes, sécurité) et `docs/adr/` (décisions d'architecture).

## Démarrage local
```bash
composer install && pnpm install
cp .env.example .env && php artisan key:generate
pnpm build
php artisan octane:start --server=frankenphp   # http://127.0.0.1:8000
```
Prérequis : PHP 8.4+, Composer 2, Node 22+, pnpm. Le premier `octane:start` (ou `octane:install --server=frankenphp`) télécharge le binaire FrankenPHP dans le dépôt (ignoré par git). Postgres 17 attendu en local (l'environnement Docker complet arrive avec la tâche 4).

## À faire par Alex : GitHub (tâche 3, dernier critère)
Rien n'a été créé sur GitHub par l'agent.
1. Créer le dépôt **privé** `app-mariage` (compte personnel ou organisation) : `gh repo create app-mariage --private --source=. --remote=origin` (sans `--push`), ou via l'interface web, sans README ni licence.
2. Pousser `main` et les branches : `git push -u origin main chore/bootstrap` (merger `chore/bootstrap` via une PR ; `main` est vide avant).
3. Protéger `main` : Settings > Branches > Add branch ruleset (ou « Branch protection rule ») sur `main` :
   - Require a pull request before merging (approvals : 0 suffit en solo) ;
   - Require status checks to pass (ajouter les checks de la CI une fois la tâche 6 faite) ;
   - Block force pushes, restrict deletions ;
   - cocher « Do not allow bypassing » (inclut les admins) pour que le push direct soit refusé aussi pour Alex.
4. Vérifier : `git push origin main` depuis un clone doit être refusé.

Note : la protection par ruleset sur un dépôt privé exige GitHub Pro/Team ; sinon, passer le dépôt en public (aucun secret dans l'historique) ou utiliser le plan adéquat.
