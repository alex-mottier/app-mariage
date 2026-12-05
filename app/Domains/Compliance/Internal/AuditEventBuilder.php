<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Internal;

use App\Support\Tenancy\WeddingBuilder;
use Carbon\CarbonInterface;
use LogicException;

/**
 * Builder du journal d'audit : ajout seul aussi pour les écritures de masse (S12). Les événements `updating` et `deleting`
 * du modèle ne couvrent que l'instance ; ce builder ferme `AuditEvent::query()->update()`, `->delete()` et leurs
 * équivalents. La seule suppression admise est `purgeOlderThan()`, réservée à la purge planifiée (tâche 46) : jamais
 * appelée depuis une route ni un contrôleur. Une garde en base (trigger Postgres, m50) reste à poser.
 *
 * @extends WeddingBuilder<AuditEvent>
 */
final class AuditEventBuilder extends WeddingBuilder
{
    /**
     * @param  array<array-key, mixed>  $values
     */
    public function update(array $values): never
    {
        throw $this->appendOnly();
    }

    public function delete(): never
    {
        throw $this->appendOnly();
    }

    public function forceDelete(): never
    {
        throw $this->appendOnly();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function increment($column, $amount = 1, array $extra = []): never
    {
        throw $this->appendOnly();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw $this->appendOnly();
    }

    /**
     * `incrementEach([], $extra)` vaut un `update($extra)` libre (contre-relecture security, B1-bis).
     *
     * @param  array<string, float|int|numeric-string>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): never
    {
        throw $this->appendOnly();
    }

    /**
     * @param  array<string, float|int|numeric-string>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): never
    {
        throw $this->appendOnly();
    }

    /**
     * @param  array<array-key, mixed>|string|null  $column
     */
    public function touch($column = null): never
    {
        throw $this->appendOnly();
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  array<array-key, mixed>|string  $uniqueBy
     * @param  array<array-key, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw $this->appendOnly();
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function insertOrIgnore(array $values): never
    {
        throw $this->appendOnly();
    }

    /**
     * @param  array<array-key, mixed>  $attributes
     * @param  array<array-key, mixed>  $values
     */
    public function updateOrInsert(array $attributes, $values = []): never
    {
        throw $this->appendOnly();
    }

    public function truncate(): never
    {
        throw $this->appendOnly();
    }

    /**
     * Seule suppression de masse admise : la purge de rétention (tâche 46), sur le mariage du contexte (scope conservé).
     */
    public function purgeOlderThan(CarbonInterface $before): int
    {
        $this->where('created_at', '<', $before);

        $deleted = parent::delete();

        return is_int($deleted) ? $deleted : 0;
    }

    private function appendOnly(): LogicException
    {
        return new LogicException('The audit log is append-only.');
    }
}
