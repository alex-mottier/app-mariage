<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Requête de base (SQL) des modèles `BelongsToWedding` : dernier rempart de l'isolation (S5), sous le builder Eloquent.
 *
 * - **Lecture** : elle ne s'exécute que si le scope du mariage a été appliqué (`markScoped()`, posé par
 *   `WeddingBuilder::applyScopes()`). `getQuery()->get()`, `newModelQuery()->get()` ou un scope retiré lèvent
 *   `UnscopedWeddingQuery` : le builder qu'on obtient par ces chemins n'a jamais reçu le `WHERE wedding_id`.
 * - **Écriture** : `wedding_id` est celui du contexte (ajouté s'il manque, refusé s'il diffère) ; jamais modifié par
 *   `update`/`increment` ; `upsert` exige `wedding_id` dans sa clé de conflit (sinon l'id d'une ligne d'un autre mariage
 *   l'écraserait) et ne l'écrase pas ; `insertUsing`, `updateFrom` et `truncate` sont refusés.
 * - **Jointure** : sur une table qui porte `wedding_id` (ou `weddings`), elle doit être liée au mariage par un `on()` sur
 *   `wedding_id` ; une sous-requête ou une expression est refusée (on ne peut pas la vérifier).
 */
class WeddingQueryBuilder extends Builder
{
    private bool $weddingScoped = false;

    /** Posé quand le scope du mariage fait partie de la requête (ou que le modèle écrit sa propre ligne). */
    public function markScoped(): void
    {
        $this->weddingScoped = true;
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

        return parent::exists();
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
        throw UnscopedWeddingQuery::forWrite('insertUsing', 'the copied rows cannot be bound to the wedding');
    }

    /**
     * @param  array<array-key, string>  $columns
     */
    public function insertOrIgnoreUsing(array $columns, $query)
    {
        throw UnscopedWeddingQuery::forWrite('insertOrIgnoreUsing', 'the copied rows cannot be bound to the wedding');
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function update(array $values)
    {
        $this->assertScoped('update');
        $this->assertWeddingIdUntouched('update', array_keys($values));

        return parent::update($values);
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function updateFrom(array $values)
    {
        throw UnscopedWeddingQuery::forWrite('updateFrom', 'it updates from another table');
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  non-empty-array<int, non-empty-string>|non-empty-string  $uniqueBy
     * @param  array<array-key, string>|null  $update
     */
    public function upsert(array $values, array|string $uniqueBy, ?array $update = null)
    {
        $this->assertScoped('upsert');

        $conflict = (array) $uniqueBy;

        if (! in_array('wedding_id', $conflict, true)) {
            throw UnscopedWeddingQuery::forWrite('upsert', 'the conflict key must include wedding_id, or the id of a row of another wedding would overwrite it');
        }

        if ($update !== null) {
            $this->assertWeddingIdUntouched('upsert', array_map(static fn (mixed $key): mixed => is_int($key) ? $update[$key] : $key, array_keys($update)));
        }

        return parent::upsert($this->withWedding($values, 'upsert'), $uniqueBy, $update);
    }

    public function delete($id = null)
    {
        $this->assertScoped('delete');

        return parent::delete($id);
    }

    public function truncate()
    {
        throw UnscopedWeddingQuery::forWrite('truncate', 'it would empty the table of every wedding');
    }

    public function join($table, $first, $operator = null, $second = null, $type = 'inner', $where = false)
    {
        $this->assertJoinBound($table, $first, $second);

        return parent::join($table, $first, $operator, $second, $type, $where);
    }

    public function crossJoin($table, $first = null, $operator = null, $second = null)
    {
        $this->assertJoinBound($table, $first, $second);

        return parent::crossJoin($table, $first, $operator, $second);
    }

    private function assertScoped(string $operation): void
    {
        if (! $this->weddingScoped) {
            throw UnscopedWeddingQuery::notScoped($operation, is_string($this->from) ? $this->from : 'a sub-query');
        }
    }

    /**
     * @param  array<array-key, mixed>  $columns
     */
    private function assertWeddingIdUntouched(string $operation, array $columns): void
    {
        foreach ($columns as $column) {
            if (is_string($column) && (str_contains($column, 'wedding_id') && preg_match('/(^|\.)wedding_id(\z|->)/', $column) === 1)) {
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
        if ($values === []) {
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
     * @param  mixed  $table  nom (avec alias éventuel), expression ou sous-requête
     */
    private function assertJoinBound(mixed $table, mixed $first, mixed $second): void
    {
        $name = is_string($table) ? trim(preg_split('/\s+as\s+|\s+/i', trim($table))[0] ?? '', '`"[]') : null;

        if ($name !== null && ! $this->isWeddingTable($name)) {
            return;
        }

        if ($name !== null && ($this->mentionsWeddingId($first) || $this->mentionsWeddingId($second) || $this->closureBindsWedding($first))) {
            return;
        }

        throw UnscopedWeddingQuery::forJoin($name ?? 'a sub-query');
    }

    private function isWeddingTable(string $table): bool
    {
        return $table === 'weddings'
            || ($this->connection instanceof Connection ? $this->connection->getSchemaBuilder()->hasColumn($table, 'wedding_id') : true);
    }

    private function mentionsWeddingId(mixed $column): bool
    {
        return is_string($column) && preg_match('/(^|\.)wedding_id\z/', $column) === 1;
    }

    /** Jointure à closure : on l'exécute sur un `JoinClause` vierge et on cherche un `on()` sur `wedding_id`. */
    private function closureBindsWedding(mixed $first): bool
    {
        if (! $first instanceof Closure) {
            return false;
        }

        $join = $this->newJoinClause($this, 'inner', 'probe');
        $first($join);

        foreach ($join->wheres as $where) {
            if (($where['type'] ?? null) === 'Column' && ($this->mentionsWeddingId($where['first'] ?? null) || $this->mentionsWeddingId($where['second'] ?? null))) {
                return true;
            }
        }

        return false;
    }
}
