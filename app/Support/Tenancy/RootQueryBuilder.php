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
 * Requête de base d'une **racine** non scopée (S5, relectures sécurité tâche 16 : A1, A6) : `weddings` (modèle `Wedding`)
 * et l'index `memberships` (modèle `MembershipIndex`, en lecture seule). Ces tables n'ont pas de scope : sans garde,
 * `$wedding->query()`, `->where()` ou `Wedding::all()` listeraient tous les mariages, et l'index tous les comptes.
 * Le nom de la table est donné au constructeur ; les messages d'erreur la nomment.
 *
 * **Liste d'autorisations** (tout le reste lève `UnscopedWeddingQuery`) :
 *
 * - **lecture** (`get`, `first`, `find`, `exists`, `count`, `cursor`) d'**un** mariage : une condition `=` sur `slug` ou
 *   `id`, complétée au plus par des conditions simples (`=`, null) liées par `and` ; colonnes et tris sont de simples
 *   noms de colonnes ; ni jointure, ni union, ni groupement, ni SQL brut, ni sous-requête ;
 * - **écriture** (`insert`, `update`, `delete`) : uniquement celle d'**une instance**, déclenchée par le modèle
 *   (`Wedding::performInsert()`, `setKeysForSaveQuery()`), jamais en masse : les événements du modèle (slug immuable et
 *   valide) s'appliquent alors ;
 * - **lecture d'une liste nommée** (`weddings` seulement, jamais l'index des appartenances) : `whereIn('id', [...])` avec
 *   au plus `MAX_IDS` identifiants, jamais `whereNotIn` ni une sous-requête : le shell lit ainsi les mariages d'un
 *   compte en une requête (les identifiants viennent de `MembershipIndex`, lecture d'un compte désigné) ;
 * - la table ne change pas : `from('autre')`, `fromSub`, `fromRaw` sont refusés ;
 * - refusés sans condition : `upsert`, `insertOrIgnore*`, `insertUsing`, `insertOrIgnoreUsing`, `updateFrom`,
 *   `updateOrInsert`, `truncate`.
 *
 * La liste des mariages n'existe que pour la console de la plateforme (S11), qui y passera par une porte auditée.
 */
final class RootQueryBuilder extends Builder
{
    /** Nombre maximal d'identifiants d'un `whereIn` (un compte n'a pas des centaines de mariages). */
    public const int MAX_IDS = 200;

    /**
     * @param  list<string>  $pinColumns  colonnes dont une condition `=` désigne **une** racine (`slug`, `id` pour `weddings` ;
     *                                    `user_id` pour l'index des appartenances, en lecture seule)
     * @param  list<string>  $inColumns  colonnes dont un `whereIn` sur une liste bornée de valeurs désigne des racines
     *                                   (`id` pour `weddings` ; aucune pour l'index des appartenances : « les membres de
     *                                   plusieurs comptes » n'existe pas)
     * @param  Closure(Builder): bool  $instanceIsWriting  vrai seulement pour **cette** requête, quand le modèle `Wedding` qui l'a
     *                                                     créée l'a reçue pour écrire sa propre ligne (`performInsert`,
     *                                                     `setKeysForSaveQuery`) ; une autre requête, même pendant
     *                                                     l'écriture (événement `creating`, `updating`), est refusée. Donné au constructeur : aucune méthode
     *                                                     (donc rien qu'un transfert d'appel puisse joindre) ne l'accorde.
     */
    public function __construct(
        ConnectionInterface $connection,
        Grammar $grammar,
        Processor $processor,
        private readonly Closure $instanceIsWriting,
        private readonly string $rootTable = 'weddings',
        private readonly array $pinColumns = ['slug', 'id'],
        private readonly array $inColumns = ['id'],
    ) {
        parent::__construct($connection, $grammar, $processor);
    }

    /** Les groupes et sous-requêtes ne portent jamais l'autorisation d'écrire. */
    public function newQuery()
    {
        return new self($this->connection, $this->grammar, $this->processor, static fn (Builder $query): bool => false, $this->rootTable, $this->pinColumns, $this->inColumns);
    }

    public function from($table, $as = null)
    {
        if ($table !== $this->rootTable || $as !== null) {
            throw UnscopedWeddingQuery::forFrom("the {$this->rootTable} table cannot be replaced");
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
        throw UnscopedWeddingQuery::forRootListing('upsert', $this->rootTable);
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function insertOrIgnore(array $values)
    {
        throw UnscopedWeddingQuery::forRootListing('insertOrIgnore', $this->rootTable);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  non-empty-array<non-empty-string>  $returning
     * @param  non-empty-array<non-empty-string>|non-empty-string|null  $uniqueBy
     * @return Collection<array-key, mixed>
     */
    public function insertOrIgnoreReturning(array $values, array $returning = ['*'], array|string|null $uniqueBy = null)
    {
        throw UnscopedWeddingQuery::forRootListing('insertOrIgnoreReturning', $this->rootTable);
    }

    /**
     * @param  array<array-key, string>  $columns
     */
    public function insertUsing(array $columns, $query)
    {
        throw UnscopedWeddingQuery::forRootListing('insertUsing', $this->rootTable);
    }

    /**
     * @param  array<array-key, string>  $columns
     */
    public function insertOrIgnoreUsing(array $columns, $query)
    {
        throw UnscopedWeddingQuery::forRootListing('insertOrIgnoreUsing', $this->rootTable);
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function updateFrom(array $values)
    {
        throw UnscopedWeddingQuery::forRootListing('updateFrom', $this->rootTable);
    }

    /**
     * @param  array<array-key, mixed>  $attributes
     * @param  array<array-key, mixed>|callable  $values
     */
    public function updateOrInsert(array $attributes, array|callable $values = [])
    {
        throw UnscopedWeddingQuery::forRootListing('updateOrInsert', $this->rootTable);
    }

    public function truncate()
    {
        throw UnscopedWeddingQuery::forRootListing('truncate', $this->rootTable);
    }

    private function columnPattern(): string
    {
        return '/\A('.preg_quote($this->rootTable, '/').'\.)?([a-z_]+|\*)\z/';
    }

    /**
     * @return list<string>
     */
    private function pins(): array
    {
        return [...$this->pinColumns, ...array_map(fn (string $column): string => $this->rootTable.'.'.$column, $this->pinColumns)];
    }

    private function consumeInstanceWrite(string $operation): void
    {
        if (! ($this->instanceIsWriting)($this)) {
            throw UnscopedWeddingQuery::forRootListing($operation, $this->rootTable);
        }
    }

    private function assertOneWedding(string $operation): void
    {
        $columns = array_merge($this->columns ?? [], $this->aggregate['columns'] ?? []);

        foreach ($columns as $column) {
            if (! is_string($column) || preg_match($this->columnPattern(), $column) !== 1) {
                throw UnscopedWeddingQuery::forRootListing($operation, $this->rootTable);
            }
        }

        foreach ($this->orders ?? [] as $order) {
            if (! is_string($order['column'] ?? null) || preg_match($this->columnPattern(), $order['column']) !== 1) {
                throw UnscopedWeddingQuery::forRootListing($operation, $this->rootTable);
            }
        }

        if (($this->unions ?? []) !== [] || ($this->joins ?? []) !== [] || ($this->groups ?? []) !== [] || ($this->havings ?? []) !== [] || ! $this->pinsOneRoot($this->wheres)) {
            throw UnscopedWeddingQuery::forRootListing($operation, $this->rootTable);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $wheres
     */
    private function pinsOneRoot(array $wheres): bool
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

                if (! $nested instanceof Builder || ! $this->isSimple($nested->wheres)) {
                    return false;
                }

                // Un groupe est accepté seulement simple partout (m19 : ni SQL brut ni sous-requête à côté de la borne) ;
                // il désigne une racine s'il la borne lui-même.
                $pinned = $this->pinsOneRoot($nested->wheres) || $pinned;

                continue;
            }

            if ($type === 'In') {
                if (! $this->isNamedList($column, $where['values'] ?? null)) {
                    return false;
                }

                $pinned = true;

                continue;
            }

            if (! in_array($type, ['Basic', 'Null', 'NotNull'], true) || ! is_string($column) || preg_match($this->columnPattern(), $column) !== 1) {
                return false;
            }

            if ($type === 'Basic') {
                $value = $where['value'] ?? null;

                if (! is_scalar($value) && $value !== null) {
                    return false;
                }

                if (($where['operator'] ?? null) === '=' && in_array($column, $this->pins(), true) && (is_string($value) || is_int($value))) {
                    $pinned = true;
                }
            }
        }

        return $pinned;
    }

    /**
     * Un groupe est simple si chacune de ses conditions (groupes imbriqués compris) est en `and` et d'un type accepté :
     * comparaison, nullité, liste nommée. Tout autre type (`raw`, `Exists`, `Sub`, `Column`, `Date`…) est refusé, même
     * s'il n'est pas lui-même la borne : il servirait d'oracle booléen à côté d'elle (m19).
     *
     * @param  array<int, array<string, mixed>>  $wheres
     */
    private function isSimple(array $wheres): bool
    {
        foreach ($wheres as $where) {
            if (($where['boolean'] ?? 'and') !== 'and') {
                return false;
            }

            $type = $where['type'] ?? null;
            $column = $where['column'] ?? null;

            if ($type === 'Nested') {
                $nested = $where['query'] ?? null;

                if (! $nested instanceof Builder || ! $this->isSimple($nested->wheres)) {
                    return false;
                }

                continue;
            }

            if ($type === 'In') {
                if (! $this->isNamedList($column, $where['values'] ?? null)) {
                    return false;
                }

                continue;
            }

            if (! in_array($type, ['Basic', 'Null', 'NotNull'], true) || ! is_string($column) || preg_match($this->columnPattern(), $column) !== 1) {
                return false;
            }

            if ($type === 'Basic' && ! is_scalar($where['value'] ?? null) && ($where['value'] ?? null) !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Une liste nommée : colonne autorisée (`$inColumns`), de 1 à `MAX_IDS` chaînes (jamais d'expression ni de
     * sous-requête : `values` ne contient alors que des valeurs liées).
     */
    private function isNamedList(mixed $column, mixed $values): bool
    {
        if (! is_string($column) || preg_match($this->columnPattern(), $column) !== 1) {
            return false;
        }

        $allowed = [...$this->inColumns, ...array_map(fn (string $name): string => $this->rootTable.'.'.$name, $this->inColumns)];

        if (! in_array($column, $allowed, true) || ! is_array($values) || $values === [] || count($values) > self::MAX_IDS) {
            return false;
        }

        foreach ($values as $value) {
            if (! is_string($value)) {
                return false;
            }
        }

        return true;
    }
}
