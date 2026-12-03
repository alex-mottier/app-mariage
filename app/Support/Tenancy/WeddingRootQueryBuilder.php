<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Database\Query\Processors\Processor;
use Illuminate\Support\Collection;

/**
 * Requête de base de `Wedding`, la racine non scopée (S5, relectures sécurité tâche 16 : A1, A6). `Wedding` n'a pas de
 * scope : sans garde, `$wedding->query()`, `->where()` ou `Wedding::all()` listeraient tous les mariages.
 *
 * **Liste d'autorisations** (tout le reste lève `UnscopedWeddingQuery`) :
 *
 * - **lecture** (`get`, `first`, `find`, `exists`, `count`, `cursor`) d'**un** mariage : une condition `=` sur `slug` ou
 *   `id`, complétée au plus par des conditions simples (`=`, null) liées par `and` ; colonnes et tris sont de simples
 *   noms de colonnes ; ni jointure, ni union, ni groupement, ni SQL brut, ni sous-requête ;
 * - **écriture** (`insert`, `update`, `delete`) : uniquement celle d'**une instance**, déclenchée par le modèle
 *   (`Wedding::performInsert()`, `setKeysForSaveQuery()`), jamais en masse : les événements du modèle (slug immuable et
 *   valide) s'appliquent alors ;
 * - la table ne change pas : `from('autre')`, `fromSub`, `fromRaw` sont refusés ;
 * - refusés sans condition : `upsert`, `insertOrIgnore*`, `insertUsing`, `insertOrIgnoreUsing`, `updateFrom`,
 *   `updateOrInsert`, `truncate`.
 *
 * La liste des mariages n'existe que pour la console de la plateforme (S11), qui y passera par une porte auditée.
 */
final class WeddingRootQueryBuilder extends Builder
{
    private const array PIN_COLUMNS = ['slug', 'id', 'weddings.slug', 'weddings.id'];

    private const string COLUMN = '/\A(weddings\.)?([a-z_]+|\*)\z/';

    /**
     * @param  Closure(Builder): bool  $instanceIsWriting  vrai seulement pour **cette** requête, quand le modèle `Wedding` qui l'a
     *                                                     créée l'a reçue pour écrire sa propre ligne (`performInsert`,
     *                                                     `setKeysForSaveQuery`) ; une autre requête, même pendant
     *                                                     l'écriture (événement `creating`, `updating`), est refusée. Donné au constructeur : aucune méthode
     *                                                     (donc rien qu'un transfert d'appel puisse joindre) ne l'accorde.
     */
    public function __construct(ConnectionInterface $connection, Grammar $grammar, Processor $processor, private readonly Closure $instanceIsWriting)
    {
        parent::__construct($connection, $grammar, $processor);
    }

    /** Les groupes et sous-requêtes ne portent jamais l'autorisation d'écrire. */
    public function newQuery()
    {
        return new self($this->connection, $this->grammar, $this->processor, static fn (Builder $query): bool => false);
    }

    public function from($table, $as = null)
    {
        if ($table !== 'weddings' || $as !== null) {
            throw UnscopedWeddingQuery::forFrom('the weddings table cannot be replaced');
        }

        return parent::from($table, $as);
    }

    public function fromRaw($expression, $bindings = [])
    {
        throw UnscopedWeddingQuery::forFrom('raw SQL cannot replace the table');
    }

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
    public function insert(array $values)
    {
        $this->consumeInstanceWrite('insert');

        return parent::insert($values);
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function insertGetId(array $values, $sequence = null)
    {
        $this->consumeInstanceWrite('insertGetId');

        return parent::insertGetId($values, $sequence);
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function update(array $values)
    {
        $this->consumeInstanceWrite('update');

        return parent::update($values);
    }

    public function delete($id = null)
    {
        $this->consumeInstanceWrite('delete');

        return parent::delete($id);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  non-empty-array<int, non-empty-string>|non-empty-string  $uniqueBy
     * @param  array<array-key, string>|null  $update
     */
    public function upsert(array $values, array|string $uniqueBy, ?array $update = null)
    {
        throw UnscopedWeddingQuery::forWeddingListing('upsert');
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function insertOrIgnore(array $values)
    {
        throw UnscopedWeddingQuery::forWeddingListing('insertOrIgnore');
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  non-empty-array<non-empty-string>  $returning
     * @param  non-empty-array<non-empty-string>|non-empty-string|null  $uniqueBy
     * @return Collection<array-key, mixed>
     */
    public function insertOrIgnoreReturning(array $values, array $returning = ['*'], array|string|null $uniqueBy = null)
    {
        throw UnscopedWeddingQuery::forWeddingListing('insertOrIgnoreReturning');
    }

    /**
     * @param  array<array-key, string>  $columns
     */
    public function insertUsing(array $columns, $query)
    {
        throw UnscopedWeddingQuery::forWeddingListing('insertUsing');
    }

    /**
     * @param  array<array-key, string>  $columns
     */
    public function insertOrIgnoreUsing(array $columns, $query)
    {
        throw UnscopedWeddingQuery::forWeddingListing('insertOrIgnoreUsing');
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function updateFrom(array $values)
    {
        throw UnscopedWeddingQuery::forWeddingListing('updateFrom');
    }

    /**
     * @param  array<array-key, mixed>  $attributes
     * @param  array<array-key, mixed>|callable  $values
     */
    public function updateOrInsert(array $attributes, array|callable $values = [])
    {
        throw UnscopedWeddingQuery::forWeddingListing('updateOrInsert');
    }

    public function truncate()
    {
        throw UnscopedWeddingQuery::forWeddingListing('truncate');
    }

    private function consumeInstanceWrite(string $operation): void
    {
        if (! ($this->instanceIsWriting)($this)) {
            throw UnscopedWeddingQuery::forWeddingListing($operation);
        }
    }

    private function assertOneWedding(string $operation): void
    {
        $columns = array_merge($this->columns ?? [], $this->aggregate['columns'] ?? []);

        foreach ($columns as $column) {
            if (! is_string($column) || preg_match(self::COLUMN, $column) !== 1) {
                throw UnscopedWeddingQuery::forWeddingListing($operation);
            }
        }

        foreach ($this->orders ?? [] as $order) {
            if (! is_string($order['column'] ?? null) || preg_match(self::COLUMN, $order['column']) !== 1) {
                throw UnscopedWeddingQuery::forWeddingListing($operation);
            }
        }

        if (($this->unions ?? []) !== [] || ($this->joins ?? []) !== [] || ($this->groups ?? []) !== [] || ($this->havings ?? []) !== [] || ! self::pinsOneWedding($this->wheres)) {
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
            $column = $where['column'] ?? null;

            if ($type === 'Nested') {
                $nested = $where['query'] ?? null;

                if (! $nested instanceof Builder) {
                    return false;
                }

                // Un groupe désigne un mariage seulement s'il est en `and` partout et simple partout.
                $pinned = self::pinsOneWedding($nested->wheres) || $pinned;

                continue;
            }

            if (! in_array($type, ['Basic', 'Null', 'NotNull'], true) || ! is_string($column) || preg_match(self::COLUMN, $column) !== 1) {
                return false;
            }

            if ($type === 'Basic') {
                $value = $where['value'] ?? null;

                if (! is_scalar($value) && $value !== null) {
                    return false;
                }

                if (($where['operator'] ?? null) === '=' && in_array($column, self::PIN_COLUMNS, true) && is_string($value)) {
                    $pinned = true;
                }
            }
        }

        return $pinned;
    }
}
