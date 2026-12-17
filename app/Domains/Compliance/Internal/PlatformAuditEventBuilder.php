<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Internal;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Builder du journal de la plateforme : ajout seul aussi pour les écritures de masse (S11). Les événements `updating` et
 * `deleting` du modèle ne couvrent que l'instance ; ce builder ferme les mises à jour et suppressions de masse.
 *
 * @extends Builder<PlatformAuditEvent>
 */
final class PlatformAuditEventBuilder extends Builder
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

    private function appendOnly(): LogicException
    {
        return new LogicException('The platform audit log is append-only.');
    }
}
