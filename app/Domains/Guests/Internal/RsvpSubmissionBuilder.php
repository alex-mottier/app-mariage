<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Support\Tenancy\WeddingBuilder;
use LogicException;

/**
 * Builder du journal des envois : ajout seul aussi pour les écritures de masse (S12, A1). Les événements `updating` et
 * `deleting` du modèle ne couvrent que l'instance ; ce builder ferme `RsvpSubmission::query()->update()`, `->insert()`
 * (qui accepterait un `answers` avec une clé santé), `->delete()` et leurs équivalents.
 *
 * Le seul ajout admis est celui du modèle (`RsvpSubmission::performInsert()` lève le drapeau le temps d'un `save()`).
 * Aucune purge de masse : la purge d'un foyer efface le journal en cascade (clé étrangère), voir 46c.
 *
 * @extends WeddingBuilder<RsvpSubmission>
 */
final class RsvpSubmissionBuilder extends WeddingBuilder
{
    /** Vrai seulement pendant l'insertion d'une instance du modèle (fermeture liée depuis `RsvpSubmission`). */
    private bool $modelInsert = false;

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function insert(array $values): bool
    {
        $this->assertModelInsert();

        return $this->query->insert($values);
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function insertGetId(array $values, ?string $sequence = null): never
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
     * @param  array<array-key, mixed>  $values
     * @param  non-empty-array<non-empty-string>  $returning
     * @param  non-empty-array<non-empty-string>|non-empty-string|null  $uniqueBy
     */
    public function insertOrIgnoreReturning(array $values, array $returning = ['*'], array|string|null $uniqueBy = null): never
    {
        throw $this->appendOnly();
    }

    /**
     * @param  array<array-key, string>  $columns
     */
    public function insertUsing(array $columns, mixed $query): never
    {
        throw $this->appendOnly();
    }

    /**
     * @param  array<array-key, string>  $columns
     */
    public function insertOrIgnoreUsing(array $columns, mixed $query): never
    {
        throw $this->appendOnly();
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function update(array $values): never
    {
        throw $this->appendOnly();
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function updateFrom(array $values): never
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
     * @param  array<array-key, mixed>  $attributes
     * @param  array<array-key, mixed>|callable  $values
     */
    public function updateOrInsert(array $attributes, $values = []): never
    {
        throw $this->appendOnly();
    }

    public function truncate(): never
    {
        throw $this->appendOnly();
    }

    private function assertModelInsert(): void
    {
        if (! $this->modelInsert) {
            throw $this->appendOnly();
        }
    }

    private function appendOnly(): LogicException
    {
        return new LogicException('The RSVP submission log is append-only.');
    }
}
