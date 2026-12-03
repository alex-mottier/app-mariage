<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;

/**
 * Requête de base de `Wedding`, la racine non scopée (S5, relecture sécurité tâche 16 : A1). `Wedding` n'a pas de scope : un
 * `$wedding->query()`, `->where()` ou `Wedding::all()` listerait tous les mariages. Ici, une lecture, une modification ou
 * une suppression en masse ne s'exécute que si la requête désigne **un seul mariage** : une condition `=` sur `slug` ou
 * `id`, et aucune condition `or` (ni jointure ni union). Les écritures d'une instance (clé primaire) et `insert` passent.
 *
 * Ce que `Wedding` rend à un appelant, c'est donc au plus un mariage connu de lui ; la liste des mariages n'existe
 * que pour la console de la plateforme (S11), qui y passera par une porte auditée, pas par ce builder.
 */
final class WeddingRootQueryBuilder extends Builder
{
    private const array PIN_COLUMNS = ['slug', 'id', 'weddings.slug', 'weddings.id'];

    /**
     * @return array<int, mixed>
     */
    protected function runSelect()
    {
        $this->assertOneWedding('select');

        return parent::runSelect();
    }

    public function exists()
    {
        $this->assertOneWedding('exists');

        return parent::exists();
    }

    public function cursor()
    {
        $this->assertOneWedding('cursor');

        return parent::cursor();
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function update(array $values)
    {
        $this->assertOneWedding('update');

        return parent::update($values);
    }

    public function delete($id = null)
    {
        if ($id === null) {
            $this->assertOneWedding('delete');
        } else {
            $this->where('weddings.id', '=', $id);
        }

        return parent::delete($id);
    }

    public function truncate()
    {
        throw UnscopedWeddingQuery::forWeddingListing('truncate');
    }

    private function assertOneWedding(string $operation): void
    {
        if ($this->unions !== null && $this->unions !== [] || $this->joins !== null && $this->joins !== [] || ! self::pinsOneWedding($this->wheres)) {
            throw UnscopedWeddingQuery::forWeddingListing($operation);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $wheres
     */
    private static function pinsOneWedding(array $wheres): bool
    {
        $pinned = false;

        foreach ($wheres as $where) {
            if (($where['boolean'] ?? 'and') !== 'and') {
                return false;
            }

            $type = $where['type'] ?? null;

            if ($type === 'Nested') {
                $nested = $where['query'] ?? null;

                if (! $nested instanceof Builder) {
                    return false;
                }

                $inner = $nested->wheres;

                // Un groupe `and` qui désigne un mariage compte ; un groupe avec un `or` ne compte pas.
                foreach ($inner as $innerWhere) {
                    if (($innerWhere['boolean'] ?? 'and') !== 'and') {
                        return false;
                    }
                }

                $pinned = self::pinsOneWedding($inner) || $pinned;
            } elseif ($type === 'Basic' && ($where['operator'] ?? null) === '=' && in_array($where['column'] ?? null, self::PIN_COLUMNS, true) && is_string($where['value'] ?? null)) {
                $pinned = true;
            } elseif (! in_array($type, ['Basic', 'Null', 'NotNull'], true) || ($where['column'] ?? null) instanceof Expression || ($where['value'] ?? null) instanceof Closure) {
                // Seules des conditions simples complètent la désignation : ni raw, ni sous-requête, ni liste de valeurs.
                return false;
            }
        }

        return $pinned;
    }
}
