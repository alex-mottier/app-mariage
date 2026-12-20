<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Internal;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Builder des textes de consentement : ajout seul aussi pour les écritures de masse (44b). Les événements `updating` et
 * `deleting` du modèle ne couvrent que l'instance ; ce builder ferme `ConsentText::query()->update()` et `->delete()`.
 * Une garde en base (trigger Postgres) reste à poser.
 *
 * @extends Builder<ConsentText>
 */
final class ConsentTextBuilder extends Builder
{
    /**
     * @param  array<array-key, mixed>  $values
     */
    public function update(array $values): never
    {
        throw $this->immutable();
    }

    public function delete(): never
    {
        throw $this->immutable();
    }

    public function forceDelete(): never
    {
        throw $this->immutable();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function increment($column, $amount = 1, array $extra = []): never
    {
        throw $this->immutable();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw $this->immutable();
    }

    /**
     * @param  array<string, float|int|numeric-string>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): never
    {
        throw $this->immutable();
    }

    /**
     * @param  array<string, float|int|numeric-string>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): never
    {
        throw $this->immutable();
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  array<array-key, mixed>|string  $uniqueBy
     * @param  array<array-key, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw $this->immutable();
    }

    public function truncate(): never
    {
        throw $this->immutable();
    }

    private function immutable(): LogicException
    {
        return new LogicException('A published consent text is never modified or deleted.');
    }
}
