<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Scope;

/**
 * Builder Eloquent des modèles `BelongsToWedding` (S5). Deux choses :
 *
 * - le scope du mariage ne se retire pas (`withoutGlobalScope`, `withoutGlobalScopes`) : les autres scopes (suppression
 *   douce) restent retirables ;
 * - quand `applyScopes()` a ajouté le scope du mariage, la requête de base est marquée (`WeddingQueryBuilder::markScoped()`)
 *   et peut s'exécuter. Une requête qui n'a jamais reçu le scope (`getQuery()`, `newModelQuery()`, scope retiré) ne
 *   s'exécute pas.
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends Builder<TModel>
 */
class WeddingBuilder extends Builder
{
    /**
     * @param  Scope<*>|class-string<Scope<*>>  $scope
     */
    public function withoutGlobalScope($scope)
    {
        if ($this->isWeddingScope($scope)) {
            throw UnscopedWeddingQuery::removedScope();
        }

        return parent::withoutGlobalScope($scope);
    }

    /**
     * @param  array<array-key, Scope<*>|class-string<Scope<*>>>|null  $scopes
     */
    public function withoutGlobalScopes(?array $scopes = null)
    {
        if ($scopes === null) {
            throw UnscopedWeddingQuery::removedScope();
        }

        foreach ($scopes as $scope) {
            if ($this->isWeddingScope($scope)) {
                throw UnscopedWeddingQuery::removedScope();
            }
        }

        return parent::withoutGlobalScopes($scopes);
    }

    /**
     * @param  array<array-key, Scope<*>|class-string<Scope<*>>>  $scopes
     */
    public function withoutGlobalScopesExcept(array $scopes = [])
    {
        return parent::withoutGlobalScopesExcept([...$scopes, WeddingScope::class]);
    }

    public function applyScopes()
    {
        $builder = parent::applyScopes();

        if (isset($builder->scopes[WeddingScope::class]) && $builder->query instanceof WeddingQueryBuilder) {
            $builder->query->markScoped();
        }

        return $builder;
    }

    /**
     * Pour le modèle qui lit ou écrit **sa propre ligne** par clé primaire (`setKeysForSaveQuery`, `performInsert`, restauration
     * d'un job) : le trait a déjà contrôlé que la ligne est celle du mariage du contexte. Interdit ailleurs (test d'archi).
     *
     * @return $this
     */
    public function forTrustedRowAccess(): static
    {
        if ($this->query instanceof WeddingQueryBuilder) {
            $this->query->markScoped();
        }

        return $this;
    }

    private function isWeddingScope(mixed $scope): bool
    {
        return $scope === WeddingScope::class || $scope instanceof WeddingScope;
    }
}
