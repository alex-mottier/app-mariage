<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;

/**
 * Requête de base (SQL) des modèles `BelongsToWedding` : dernier rempart de l'isolation (S5), sous le builder Eloquent.
 * Ces gardes ne s'appliquent qu'aux tables de mariage (`WeddingTables`) : une table pivot ordinaire passe sans contrôle.
 *
 * - **Lecture** : elle ne s'exécute que si le scope du mariage a été appliqué (drapeau posé par
 *   `WeddingBuilder::applyScopes()`). `getQuery()->get()`, `newModelQuery()->get()` ou un scope retiré lèvent
 *   `UnscopedWeddingQuery`. `from()` ne change pas de table.
 * - **Sous-requête** (`whereExists`, `whereIn`, `selectSub`, `addSelect`, `union`, `where(col, op, closure)`…) : sur une
 *   table de mariage, seule la requête d'un builder Eloquent scopé est acceptée ; une closure ou une requête construite à
 *   la main, qui ne reçoivent jamais le scope, sont refusées. Patron : `whereIn('id', Autre::query()->select('id'))`,
 *   `whereHas()`, `withCount()`.
 * - **Écriture** : `wedding_id` est celui du contexte (ajouté s'il manque, refusé s'il diffère) ; jamais modifié par
 *   `update`/`increment` ; `upsert` exige `wedding_id` dans sa clé de conflit (sinon l'id d'une ligne d'un autre mariage
 *   l'écraserait) et ne l'écrase pas ; `insertUsing`, `updateFrom` et `truncate` sont refusés.
 * - **Jointure** sur une table de mariage : exactement `on <jointe>.wedding_id = <base>.wedding_id` (ou `weddings.id =
 *   <base>.wedding_id`), opérateur `=`, aucune condition `or`. Les relations `hasMany`/`belongsTo`/`belongsToMany` (pivot
 *   de mariage) la posent ; `hasManyThrough` n'est pas pris en charge.
 */
class WeddingQueryBuilder extends Builder
{
    /** Protégé : seul `WeddingBuilder` le pose, par une fermeture liée (voir `WeddingBuilder::markBase()`). */
    protected bool $weddingScoped = false;

    /**
     * Colonne `wedding_id` que la requête du pivot de mariage impose **à la compilation** (`WeddingPivotQueryBuilder` seul la
     * pose, par son constructeur ; aucune méthode publique ne la fixe ni ne la change).
     */
    protected ?string $pinnedColumn = null;

    /**
     * La requête **telle qu'elle sera compilée** : toutes les conditions de l'appelant (y compris un `or`) dans un groupe,
     * puis `and <colonne> = <mariage du contexte>`. C'est un clone libéré de la borne : l'original garde la sienne, et un
     * `orWhere` ajouté après coup reste enfermé à la compilation suivante. Utilisé par `toSql()` et `getBindings()` (donc
     * `get`, `first`, `cursor`, `lazy`, `chunk`, les sous-requêtes `whereIn`, `addSelect`, `union`…), par `exists`,
     * `update` et `delete`, et substitué aux sous-requêtes que la grammaire compile sans passer par `toSql()`.
     */
    private function bounded(): static
    {
        if ($this->pinnedColumn === null) {
            return $this;
        }

        $bounded = clone $this;
        $bounded->pinnedColumn = null;
        $bounded->wheres = [];
        $bounded->setBindings([], 'where');

        if ($this->wheres !== []) {
            $group = $this->forNestedWhere();
            $group->wheres = $this->wheres;
            $group->setBindings($this->bindings['where'], 'where');
            $bounded->addNestedWhereQuery($group);
        }

        return $bounded->where($this->pinnedColumn, '=', app(WeddingContext::class)->id());
    }

    private static function unpinned(mixed $query): mixed
    {
        return $query instanceof self ? $query->bounded() : $query;
    }

    public function toSql()
    {
        return $this->pinnedColumn === null ? parent::toSql() : $this->bounded()->toSql();
    }

    public function getBindings()
    {
        return $this->pinnedColumn === null ? parent::getBindings() : $this->bounded()->getBindings();
    }

    public function isWeddingScoped(): bool
    {
        return $this->weddingScoped;
    }

    /**
     * Une requête sur la même table (avec un alias éventuel) reste permise : `setModel()` pose la table, et la requête
     * d'existence d'une relation sur elle-même la renomme. Tout autre changement (`from('autre')`, `fromSub`) est refusé.
     */
    public function from($table, $as = null)
    {
        /** @var mixed $table */
        /** @var mixed $as */
        if (! is_string($table) || ($as !== null && ! is_string($as))) {
            throw UnscopedWeddingQuery::forFrom('only a table name is accepted, never a sub-query or an expression');
        }

        if (is_string($this->from) && self::tableOf($this->from) !== self::tableOf($table)) {
            throw UnscopedWeddingQuery::forFrom("[{$this->from}] cannot become [{$table}]");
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
        $this->assertScoped('select');

        return parent::runSelect();
    }

    public function exists()
    {
        $this->assertScoped('exists');

        return $this->pinnedColumn === null ? parent::exists() : $this->bounded()->exists();
    }

    public function cursor()
    {
        $this->assertScoped('cursor');

        return parent::cursor();
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function insert(array $values)
    {
        $this->assertScoped('insert');

        return parent::insert($this->withWedding($values, 'insert'));
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function insertOrIgnore(array $values)
    {
        $this->assertScoped('insertOrIgnore');

        return parent::insertOrIgnore($this->withWedding($values, 'insertOrIgnore'));
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  non-empty-array<non-empty-string>  $returning
     * @param  non-empty-array<non-empty-string>|non-empty-string|null  $uniqueBy
     * @return Collection<array-key, mixed>
     */
    public function insertOrIgnoreReturning(array $values, array $returning = ['*'], array|string|null $uniqueBy = null)
    {
        $this->assertScoped('insertOrIgnoreReturning');

        return parent::insertOrIgnoreReturning($this->withWedding($values, 'insertOrIgnoreReturning'), $returning, $uniqueBy);
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function insertGetId(array $values, $sequence = null)
    {
        $this->assertScoped('insertGetId');

        /** @var array<string, mixed> $row */
        $row = $this->withWedding($values, 'insertGetId');

        return parent::insertGetId($row, $sequence);
    }

    /**
     * @param  array<array-key, string>  $columns
     */
    public function insertUsing(array $columns, $query)
    {
        $this->refuseOnWeddingTable('insertUsing', 'the copied rows cannot be bound to the wedding');

        return parent::insertUsing($columns, $query);
    }

    /**
     * @param  array<array-key, string>  $columns
     */
    public function insertOrIgnoreUsing(array $columns, $query)
    {
        $this->refuseOnWeddingTable('insertOrIgnoreUsing', 'the copied rows cannot be bound to the wedding');

        return parent::insertOrIgnoreUsing($columns, $query);
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function update(array $values)
    {
        $this->assertScoped('update');
        $this->assertWeddingIdUntouched('update', array_keys($values));

        return $this->pinnedColumn === null ? parent::update($values) : $this->bounded()->update($values);
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function updateFrom(array $values)
    {
        $this->refuseOnWeddingTable('updateFrom', 'it updates from another table');

        return parent::updateFrom($values);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  non-empty-array<int, non-empty-string>|non-empty-string  $uniqueBy
     * @param  array<array-key, string>|null  $update
     */
    public function upsert(array $values, array|string $uniqueBy, ?array $update = null)
    {
        $this->assertScoped('upsert');

        if ($this->guarded()) {
            if (! in_array('wedding_id', (array) $uniqueBy, true)) {
                throw UnscopedWeddingQuery::forWrite('upsert', 'the conflict key must include wedding_id, or the id of a row of another wedding would overwrite it');
            }

            if ($update !== null) {
                $this->assertWeddingIdUntouched('upsert', array_map(static fn (mixed $key): mixed => is_int($key) ? $update[$key] : $key, array_keys($update)));
            }
        }

        return parent::upsert($this->withWedding($values, 'upsert'), $uniqueBy, $update);
    }

    public function delete($id = null)
    {
        $this->assertScoped('delete');

        return $this->pinnedColumn === null ? parent::delete($id) : $this->bounded()->delete($id);
    }

    public function truncate()
    {
        $this->refuseOnWeddingTable('truncate', 'it would empty the table of every wedding');

        parent::truncate();
    }

    /**
     * @param  string  $table
     */
    public function join($table, $first, $operator = null, $second = null, $type = 'inner', $where = false)
    {
        parent::join($table, $first, $operator, $second, $type, $where);

        $this->assertLastJoinBound();

        return $this;
    }

    public function crossJoin($table, $first = null, $operator = null, $second = null)
    {
        parent::crossJoin($table, $first, $operator, $second);

        $this->assertLastJoinBound();

        return $this;
    }

    /**
     * @param  mixed  $query
     * @return array<int, mixed>
     */
    protected function parseSub($query)
    {
        $this->assertSubQuery($query);

        return parent::parseSub($query);
    }

    public function addWhereExistsQuery(Builder $query, $boolean = 'and', $not = false)
    {
        $this->assertSubQuery($query);

        // La grammaire compile ce `exists (…)` sans appeler `toSql()` : on lui donne la requête déjà bornée.
        $bounded = self::unpinned($query);

        return parent::addWhereExistsQuery($bounded instanceof Builder ? $bounded : $query, $boolean, $not);
    }

    protected function whereSub($column, $operator, $callback, $boolean)
    {
        parent::whereSub($column, $operator, $callback, $boolean);

        $key = array_key_last($this->wheres);

        if ($key === null) {
            // Impossible après l'appel parent ; refus plutôt que de laisser passer une sous-requête non bornée.
            throw new \LogicException('Sous-requête introuvable après son ajout.');
        }

        $this->assertSubQuery($this->wheres[$key]['query'] ?? null);
        $this->wheres[$key]['query'] = self::unpinned($this->wheres[$key]['query'] ?? null);

        return $this;
    }

    public function union($query, $all = false)
    {
        parent::union($query, $all);

        $unions = $this->unions ?? [];
        $key = array_key_last($unions);

        if ($key === null) {
            // Impossible après l'appel parent ; refus plutôt que de laisser passer une sous-requête non bornée.
            throw new \LogicException('Sous-requête introuvable après son ajout.');
        }

        $this->assertSubQuery($unions[$key]['query'] ?? null);
        $this->unions[$key]['query'] = self::unpinned($this->unions[$key]['query'] ?? null);

        return $this;
    }

    /**
     * Les tables d'une requête qui ne sont pas des tables de mariage n'ont rien à protéger.
     */
    private function guarded(): bool
    {
        return ! is_string($this->from) || app(WeddingTables::class)->isWeddingTable($this->connection, self::tableOf($this->from));
    }

    private function isWeddingTable(string $table): bool
    {
        return app(WeddingTables::class)->isWeddingTable($this->connection, self::tableOf($table));
    }

    private function assertScoped(string $operation): void
    {
        if (! $this->weddingScoped && $this->guarded()) {
            throw UnscopedWeddingQuery::notScoped($operation, is_string($this->from) ? $this->from : 'a sub-query');
        }
    }

    private function refuseOnWeddingTable(string $operation, string $reason): void
    {
        if ($this->guarded()) {
            throw UnscopedWeddingQuery::forWrite($operation, $reason);
        }
    }

    /**
     * @param  array<array-key, mixed>  $columns
     */
    private function assertWeddingIdUntouched(string $operation, array $columns): void
    {
        if (! $this->guarded()) {
            return;
        }

        foreach ($columns as $column) {
            if (is_string($column) && preg_match('/(^|\.)wedding_id(\z|->)/', $column) === 1) {
                throw UnscopedWeddingQuery::forWrite($operation, 'wedding_id never changes after creation');
            }
        }
    }

    /**
     * Une ligne ou plusieurs : `wedding_id` du contexte ajouté s'il manque, refusé s'il diffère.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private function withWedding(array $values, string $operation): array
    {
        if ($values === [] || ! $this->guarded()) {
            return $values;
        }

        $expected = app(WeddingContext::class)->id();
        $isBatch = array_is_list($values) && is_array($values[0]);

        $rows = array_map(function (mixed $row) use ($expected, $operation): array {
            $row = is_array($row) ? $row : [];
            $actual = $row['wedding_id'] ?? $expected;

            if ($actual !== $expected) {
                throw WeddingContextMismatch::forForeignRow($expected, is_string($actual) ? $actual : get_debug_type($actual), $operation);
            }

            return [...$row, 'wedding_id' => $expected];
        }, $isBatch ? $values : [$values]);

        return $isBatch ? $rows : $rows[0];
    }

    /**
     * Une sous-requête qui lit une table de mariage doit venir d'un builder Eloquent scopé. Une closure (`forSubQuery()`)
     * ou une requête construite à la main n'a jamais reçu le scope : elle lirait tous les mariages (valeur renvoyée par
     * `addSelect`, lignes d'un `union`, oracle de `whereExists`).
     */
    private function assertSubQuery(mixed $query): void
    {
        if ($query instanceof Relation) {
            $query = $query->getQuery();
        }

        if ($query instanceof EloquentBuilder) {
            $model = $query->getModel();

            if ($this->isWeddingTable($model->getTable()) && ! in_array(BelongsToWedding::class, class_uses_recursive($model), true)) {
                throw UnscopedWeddingQuery::forSubQuery($model->getTable());
            }

            $query = $query->toBase();
        }

        if (! $query instanceof Builder) {
            throw UnscopedWeddingQuery::forSubQuery('raw SQL');
        }

        $scoped = $query instanceof self && $query->weddingScoped;

        if (! is_string($query->from)) {
            throw UnscopedWeddingQuery::forSubQuery('an expression');
        }

        if ($this->isWeddingTable($query->from) && ! $scoped) {
            throw UnscopedWeddingQuery::forSubQuery(self::tableOf($query->from));
        }

        foreach ($query->joins ?? [] as $join) {
            if (! is_string($join->table)) {
                throw UnscopedWeddingQuery::forSubQuery('an expression');
            }

            if ($this->isWeddingTable($join->table) && ! $scoped && ! self::joinPinsWedding($join)) {
                throw UnscopedWeddingQuery::forSubQuery(self::tableOf($join->table));
            }
        }
    }

    /**
     * La jointure d'un pivot de mariage vers un modèle global (`WeddingBelongsToMany`) : `and pivot.wedding_id = <mariage du
     * contexte>` dans le `on`, sans `or`. Un `or` de l'appelant, hors du `on`, ne la contourne pas.
     */
    private static function joinPinsWedding(JoinClause $join): bool
    {
        if (! is_string($join->table)) {
            return false;
        }

        $column = self::identOf($join->table).'.wedding_id';
        $expected = app(WeddingContext::class)->id();
        $pinned = false;

        foreach ($join->wheres as $where) {
            if (($where['boolean'] ?? 'and') !== 'and') {
                return false;
            }

            if (($where['type'] ?? null) === 'Basic' && ($where['column'] ?? null) === $column && ($where['operator'] ?? null) === '=' && ($where['value'] ?? null) === $expected) {
                $pinned = true;
            }
        }

        return $pinned;
    }

    private function assertLastJoinBound(): void
    {
        $joins = $this->joins ?? [];
        $join = end($joins);

        if (! $join instanceof JoinClause) {
            return;
        }

        $table = $join->table;

        if (! is_string($table) || ! is_string($this->from)) {
            throw UnscopedWeddingQuery::forJoin(is_string($table) ? $table : 'a sub-query', is_string($this->from) ? $this->from : 'a sub-query');
        }

        if (! $this->isWeddingTable($table)) {
            return;
        }

        $joined = self::identOf($table);
        $base = self::identOf($this->from);
        $joinedColumn = self::tableOf($table) === 'weddings' ? 'id' : 'wedding_id';
        $bound = false;

        foreach ($join->wheres as $where) {
            $type = $where['type'] ?? null;

            if (($where['boolean'] ?? 'and') !== 'and' || ! in_array($type, ['Column', 'Basic'], true) || ($where['first'] ?? $where['column'] ?? null) instanceof Expression) {
                throw UnscopedWeddingQuery::forJoin($joined, $base);
            }

            if ($type === 'Column' && ($where['operator'] ?? null) === '=' && self::sameColumns([$where['first'] ?? null, $where['second'] ?? null], ["{$joined}.{$joinedColumn}", "{$base}.wedding_id"])) {
                $bound = true;
            }
        }

        if (! $bound) {
            throw UnscopedWeddingQuery::forJoin($joined, $base);
        }
    }

    /**
     * @param  array<int, mixed>  $actual
     * @param  array<int, string>  $expected
     */
    private static function sameColumns(array $actual, array $expected): bool
    {
        $normalize = static fn (mixed $c): string => is_string($c) ? strtolower(str_replace(['`', '"', '[', ']'], '', $c)) : '';
        $a = array_map($normalize, $actual);
        $e = array_map($normalize, $expected);

        return ($a[0] === $e[0] && $a[1] === $e[1]) || ($a[0] === $e[1] && $a[1] === $e[0]);
    }

    /** « notes as n » -> « notes ». */
    private static function tableOf(string $table): string
    {
        return trim(preg_split('/\s+as\s+|\s+/i', trim($table))[0] ?? '', '`"[]');
    }

    /** « notes as n » -> « n » (l'alias, sinon la table). */
    private static function identOf(string $table): string
    {
        $parts = preg_split('/\s+as\s+|\s+/i', trim($table)) ?: [];

        return trim($parts[1] ?? $parts[0] ?? '', '`"[]');
    }
}
