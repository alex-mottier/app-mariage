<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Query\JoinClause;

/**
 * `belongsToMany` d'un modèle `BelongsToWedding` (le trait la fournit : `newBelongsToMany()`). Deux cas :
 *
 * - **Pivot ordinaire** (sans `wedding_id`) : rien de plus, `attach`/`detach`/`sync` marchent comme partout ;
 * - **Pivot de mariage** (la table du pivot porte `wedding_id`) : la jointure du pivot est
 *   `on pivot.related_key = related.id and pivot.wedding_id = related.wedding_id` (la forme que `WeddingQueryBuilder`
 *   accepte) ; les lectures, `attach`, `detach`, `sync`, `updateExistingPivot` ne touchent que les lignes du mariage
 *   courant, et `attach` y écrit son `wedding_id` (voir `WeddingQueryBuilder::insert()`). Si le modèle lié n'a pas de
 *   scope (une table globale), la jointure ne peut pas lier les mariages : le pivot est alors borné par un `where`.
 *
 * Rien ne vérifie que l'id attaché appartient au mariage : une clé étrangère composite `(wedding_id, x_id)` dans la
 * migration du pivot l'impose en base (ADR 007). `morphToMany` et `hasManyThrough` ne sont pas pris en charge.
 *
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 * @template TPivotModel of Pivot = Pivot
 * @template TAccessor of string = 'pivot'
 *
 * @extends BelongsToMany<TRelatedModel, TDeclaringModel, TPivotModel, TAccessor>
 */
class WeddingBelongsToMany extends BelongsToMany
{
    protected function performJoin($query = null)
    {
        $query = $query ?: $this->query;

        $query->join($this->table, function (JoinClause $join): void {
            $join->on($this->getQualifiedRelatedKeyName(), '=', $this->getQualifiedRelatedPivotKeyName());

            if ($this->pivotIsWeddingTable()) {
                if ($this->relatedIsWeddingModel()) {
                    $join->on($this->table.'.wedding_id', '=', $this->related->qualifyColumn('wedding_id'));
                } else {
                    // Modèle lié global : la borne est dans le `on` (jamais dans un `where`, qu'un `or` de l'appelant absorberait).
                    $join->where($this->table.'.wedding_id', '=', app(WeddingContext::class)->id());
                }
            }
        });

        return $this;
    }

    public function newPivotStatement()
    {
        $connection = $this->parent->newModelQuery()->getQuery()->getConnection();

        if ($this->pivotIsWeddingTable() && $connection instanceof Connection) {
            // Borne donnée à la construction : compilée avec la requête, quelles que soient les conditions de l'appelant.
            return (new WeddingPivotQueryBuilder($connection, $connection->getQueryGrammar(), $connection->getPostProcessor(), $this->table.'.wedding_id'))->from($this->table);
        }

        // Toujours une requête de base de mariage, même si le modèle lié est global : elle borne les écritures du pivot.
        return $this->parent->newModelQuery()->getQuery()->newQuery()->from($this->table);
    }

    private function pivotIsWeddingTable(): bool
    {
        $connection = $this->query->getQuery()->getConnection();

        return app(WeddingTables::class)->isWeddingTable($connection, $this->table);
    }

    private function relatedIsWeddingModel(): bool
    {
        return in_array(BelongsToWedding::class, class_uses_recursive($this->related), true);
    }
}
