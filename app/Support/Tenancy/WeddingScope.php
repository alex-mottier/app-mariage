<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Scope global des modèles `BelongsToWedding`. Sans état : le mariage est lu dans le conteneur à chaque requête SQL,
 * et son absence lève une exception (fail-closed).
 *
 * @implements Scope<Model>
 */
final class WeddingScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('wedding_id'), app(WeddingContext::class)->id());
    }
}
