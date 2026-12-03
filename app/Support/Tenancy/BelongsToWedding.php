<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Domains\Core\Internal\Wedding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * À utiliser sur tout modèle de table métier (colonne `wedding_id`, S5) :
 *
 * - scope global sur `wedding_id` ; sans mariage courant, toute requête lève `MissingWeddingContext` ;
 * - à la création, `wedding_id` est rempli depuis le contexte ; une valeur explicite doit être celle du contexte ;
 * - `wedding_id` ne peut pas changer ensuite.
 *
 * Ne pas mettre `wedding_id` dans `#[Fillable]`. Contourner le scope (`withoutGlobalScopes`) est interdit hors liste
 * blanche : test d'architecture en tâche 16.
 *
 * @mixin Model
 */
trait BelongsToWedding
{
    public static function bootBelongsToWedding(): void
    {
        static::addGlobalScope(new WeddingScope);

        static::creating(function (Model $model): void {
            $expected = app(WeddingContext::class)->id();
            $actual = $model->getAttribute('wedding_id');

            if ($actual === null) {
                $model->setAttribute('wedding_id', $expected);
            } elseif ($actual !== $expected) {
                throw WeddingContextMismatch::forWrite($expected, is_string($actual) ? $actual : get_debug_type($actual));
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('wedding_id')) {
                throw WeddingContextMismatch::forMove();
            }
        });
    }

    /**
     * @return BelongsTo<Wedding, $this>
     */
    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }
}
