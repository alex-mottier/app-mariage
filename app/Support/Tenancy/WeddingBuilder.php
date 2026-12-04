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
 * - quand `applyScopes()` a ajouté le scope du mariage, la requête de base est marquée (drapeau protégé de `WeddingQueryBuilder`)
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

    /** Vrai une fois les conditions de l'appelant mises entre parenthèses (le scope s'ajoute ensuite par `and`). */
    private bool $callerWheresGrouped = false;

    public function applyScopes()
    {
        if (! $this->callerWheresGrouped && isset($this->scopes[WeddingScope::class]) && $this->query->wheres !== []) {
            $grouped = clone $this;
            $grouped->groupCallerWheres();
            $grouped->callerWheresGrouped = true;

            return $grouped->applyScopes();
        }

        $builder = parent::applyScopes();

        if (isset($builder->scopes[WeddingScope::class]) && $builder->query instanceof WeddingQueryBuilder) {
            self::markBase($builder->query);
        }

        return $builder;
    }

    /**
     * Toutes les conditions de l'appelant, quelles qu'elles soient (`whereRaw('1=1 or 1=1')`, `Expression`, `orWhere`),
     * deviennent un seul groupe `( … )` : le scope `AND wedding_id = ?` ne peut pas être absorbé par un `or`.
     */
    private function groupCallerWheres(): void
    {
        $query = $this->query;
        $group = $query->forNestedWhere();
        $group->wheres = $query->wheres;
        $group->setBindings($query->getRawBindings()['where'], 'where');

        $query->wheres = [];
        $query->setBindings([], 'where');
        $query->addNestedWhereQuery($group);
    }

    /**
     * Pour le modèle qui lit ou écrit **sa propre ligne** par clé primaire (`setKeysForSaveQuery`, `performInsert`, restauration
     * d'un job) : le trait a déjà contrôlé que la ligne est celle du mariage du contexte. Interdit ailleurs (test d'archi).
     *
     * @return $this
     */
    protected function forTrustedRowAccess(): static
    {
        if ($this->query instanceof WeddingQueryBuilder) {
            self::markBase($this->query);
        }

        return $this;
    }

    /**
     * Marque la requête de base comme portant le scope du mariage. Ni `markScoped()` ni `forTrustedRowAccess()` ne sont
     * publics : un transfert d'appel (`Relation::__call`, `Builder::__call`) ne les atteint pas. PHP n'a pas de visibilité
     * « amie » : le drapeau (protégé) est posé par une fermeture liée à la requête, depuis ce seul fichier ; le trait
     * appelle `forTrustedRowAccess()` de la même façon (`BelongsToWedding::trusted()`).
     */
    private static function markBase(WeddingQueryBuilder $query): void
    {
        (function (): void {
            $this->weddingScoped = true;
        })->call($query);
    }

    private function isWeddingScope(mixed $scope): bool
    {
        return $scope === WeddingScope::class || $scope instanceof WeddingScope;
    }
}
