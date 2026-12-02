# App mariage

Voir `CLAUDE.md` (règles, commandes, sécurité) et `docs/adr/` (décisions d'architecture).

## Démarrage local

```bash
composer install && pnpm install
cp .env.example .env && php artisan key:generate
pnpm build
php artisan octane:start --server=frankenphp   # http://127.0.0.1:8000
```

Prérequis : PHP 8.4+, Composer 2, Node 22+, pnpm. Le premier `octane:start` (ou `octane:install --server=frankenphp`) télécharge le binaire FrankenPHP dans le dépôt (ignoré par git).

La page d'accueil ne demande pas de base : `.env.example` stocke sessions et cache en fichiers. Pour les pages qui lisent la base (connexion, inscription), il faut un Postgres 17 local avec la base et l'utilisateur de `DB_*` dans `.env`, puis `php artisan migrate`. L'environnement Docker complet (Postgres compris) arrive avec la tâche 4 ; sessions et cache repasseront alors en `database`.

## À faire par Alex : GitHub (tâche 3, dernier critère)

Rien n'a été créé sur GitHub par l'agent.

1. Créer le dépôt **privé** `app-mariage` (compte personnel ou organisation) : `gh repo create app-mariage --private --source=. --remote=origin` (sans `--push`), ou via l'interface web, sans README ni licence.
2. Créer `main` (elle n'existe pas encore en local) avec un commit vide, y raccrocher `chore/bootstrap`, puis pousser :
    ```bash
    git switch --orphan main
    git commit --allow-empty -m "chore: initial commit"
    git push -u origin main
    git switch chore/bootstrap
    git rebase --onto main --root   # sinon GitHub refuse la PR (historiques sans ancêtre commun)
    git push -u origin chore/bootstrap
    ```
    Puis ouvrir la PR `chore/bootstrap` → `main` et la merger.
3. Protéger `main` : Settings > Branches > Add branch ruleset (ou « Branch protection rule ») sur `main` :
    - Require a pull request before merging (approvals : 0 suffit en solo) ;
    - Require status checks to pass (ajouter les checks de la CI une fois la tâche 6 faite) ;
    - Block force pushes, restrict deletions ;
    - cocher « Do not allow bypassing » (inclut les admins) pour que le push direct soit refusé aussi pour Alex.
4. Vérifier : `git push origin main` depuis un clone doit être refusé.

Note : la protection par ruleset sur un dépôt privé exige GitHub Pro/Team ; sinon, passer le dépôt en public (aucun secret dans l'historique) ou utiliser le plan adéquat.
