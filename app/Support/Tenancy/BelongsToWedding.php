<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Domains\Core\Internal\Wedding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Query\Builder as QueryBuilder;
use LogicException;

/**
 * À utiliser sur tout modèle de table métier (colonne `wedding_id`, S5) :
 *
 * - scope global sur `wedding_id` ; sans mariage courant, toute requête lève `MissingWeddingContext` ;
 * - à la création, `wedding_id` est rempli depuis le contexte ; une valeur explicite doit être celle du contexte ;
 * - `wedding_id` ne peut pas changer ensuite ;
 * - modifier, supprimer, restaurer ou supprimer définitivement une ligne exige que **la ligne soit du mariage du
 *   contexte** (et un contexte) : un modèle d'un autre mariage, chargé sans scope (`unserialize` d'un job, `hydrate`,
 *   `newFromBuilder`), ne peut rien écrire. Le contrôle est dans les événements **et** dans `performInsert`,
 *   `performUpdate` et `setKeysForSaveQuery`, que `saveQuietly()`, `deleteQuietly()` et `withoutEvents()` n'évitent pas ;
 * - le builder (`WeddingBuilder`) et la requête de base (`WeddingQueryBuilder`) refusent à l'exécution le retrait du scope,
 *   `getQuery()`/`newModelQuery()` sans scope, `insert`/`upsert`/`update` qui touchent `wedding_id`, `truncate` et les
 *   jointures non liées au mariage. `newQueryWithoutScopes()` reste borné au mariage.
 *
 * Ne pas mettre `wedding_id` dans `#[Fillable]`. Le test d'architecture (tests/Arch/TenantBypassTest.php) double ces
 * protections : les appels contournants sont interdits hors liste blanche, fichier par fichier.
 *
 * @phpstan-require-extends Model
 */
trait BelongsToWedding
{
    public static function bootBelongsToWedding(): void
    {
        static::addGlobalScope(new WeddingScope);

        static::creating(function (Model $model): void {
            self::fillWeddingOf($model);
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('wedding_id')) {
                throw WeddingContextMismatch::forMove();
            }

            self::assertWeddingOwns($model, 'update');
        });

        static::deleting(function (Model $model): void {
            self::assertWeddingOwns($model, 'delete');
        });

        // Suppression douce : `restoring` et `forceDeleting` n'existent que si le modèle utilise `SoftDeletes`.
        if (method_exists(static::class, 'restoring')) {
            static::restoring(function (Model $model): void {
                self::assertWeddingOwns($model, 'restore');
            });
        }

        if (method_exists(static::class, 'forceDeleting')) {
            static::forceDeleting(function (Model $model): void {
                self::assertWeddingOwns($model, 'force delete');
            });
        }
    }

    /**
     * La ligne (telle qu'en base) est celle du mariage du contexte (m51 : un sujet d'audit d'un autre mariage est refusé).
     * Sans contexte, `MissingWeddingContext`.
     */
    public function belongsToContextWedding(): bool
    {
        return ($this->getOriginal('wedding_id') ?? $this->getAttribute('wedding_id')) === app(WeddingContext::class)->id();
    }

    /**
     * @return BelongsTo<Wedding, $this>
     */
    public function wedding(): BelongsTo
    {
        return $this->belongsTo(Wedding::class);
    }

    /**
     * @param  QueryBuilder  $query
     * @return Builder<*>
     */
    public function newEloquentBuilder($query)
    {
        $builder = parent::newEloquentBuilder($query);

        if ($builder instanceof WeddingBuilder) {
            return $builder;
        }

        // Un builder personnalisé (`#[UseEloquentBuilder]`) doit étendre `WeddingBuilder`, sinon il perdrait les gardes.
        if ($builder::class !== Builder::class) {
            throw new LogicException(static::class.' uses BelongsToWedding: a custom Eloquent builder must extend '.WeddingBuilder::class.'.');
        }

        return (new WeddingBuilder($query))->setModel($this);
    }

    protected function newBaseQueryBuilder(): QueryBuilder
    {
        $connection = $this->getConnection();

        return new WeddingQueryBuilder($connection, $connection->getQueryGrammar(), $connection->getPostProcessor());
    }

    /**
     * `belongsToMany` : pivot ordinaire ou pivot de mariage, voir `WeddingBelongsToMany`.
     *
     * @param  Builder<Model>  $query
     * @param  string|class-string<Model>  $table
     * @param  string  $foreignPivotKey
     * @param  string  $relatedPivotKey
     * @param  string  $parentKey
     * @param  string  $relatedKey
     * @param  string|null  $relationName
     * @return BelongsToMany<Model, Model, Pivot>
     */
    protected function newBelongsToMany(
        Builder $query,
        Model $parent,
        $table,
        $foreignPivotKey,
        $relatedPivotKey,
        $parentKey,
        $relatedKey,
        $relationName = null,
    ) {
        /** @var WeddingBelongsToMany<Model, Model> $relation */
        $relation = new WeddingBelongsToMany($query, $parent, $table, $foreignPivotKey, $relatedPivotKey, $parentKey, $relatedKey, $relationName);

        return $relation;
    }

    /**
     * Pour un modèle de mariage, « sans scopes » reste borné au mariage : `refresh()`, `fresh()` et `increment()` lisent
     * la ligne par sa clé primaire et ne doivent jamais atteindre celle d'un autre mariage.
     *
     * @return Builder<static>
     */
    public function newQueryWithoutScopes()
    {
        return $this->newModelQuery()
            ->with($this->with)
            ->withCount($this->withCount)
            ->withGlobalScope(WeddingScope::class, new WeddingScope);
    }

    /**
     * Restauration d'un modèle porté par un job : le worker n'a pas encore de contexte (`RestoreWeddingContext` le pose
     * ensuite et vérifie l'appartenance de chaque modèle), donc la lecture par clé primaire se fait sans scope.
     *
     * @param  array<array-key, mixed>|int|string  $ids
     * @return Builder<static>
     */
    public function newQueryForRestoration($ids)
    {
        $query = $this->newModelQuery()->with($this->with)->withCount($this->withCount);

        return self::trusted($query)->whereKey($ids);
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function performInsert(Builder $query)
    {
        self::fillWeddingOf($this);

        return parent::performInsert(self::trusted($query));
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function performUpdate(Builder $query)
    {
        if ($this->isDirty('wedding_id')) {
            throw WeddingContextMismatch::forMove();
        }

        self::assertWeddingOwns($this, 'update');

        return parent::performUpdate($query);
    }

    /**
     * Toute écriture d'une ligne par clé primaire (mise à jour, suppression, suppression douce, `increment`) passe par
     * ici : la ligne doit être celle du mariage du contexte, et la requête est bornée à ce mariage. `SoftDeletes` définit
     * son propre `performDeleteOnModel` (collision de traits) : c'est ce point commun qui couvre aussi `deleteQuietly()`.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query)
    {
        self::assertWeddingOwns($this, 'write');

        parent::setKeysForSaveQuery($query);

        $query->where($this->qualifyColumn('wedding_id'), app(WeddingContext::class)->id());

        return self::trusted($query);
    }

    /**
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    private static function trusted(Builder $query): Builder
    {
        if ($query instanceof WeddingBuilder) {
            // Méthode protégée (m12) : appelée par une fermeture liée au builder, comme `WeddingBuilder::markBase()`.
            (function (): void {
                $this->forTrustedRowAccess();
            })->call($query);
        }

        return $query;
    }

    private static function fillWeddingOf(Model $model): void
    {
        $expected = app(WeddingContext::class)->id();
        $actual = $model->getAttribute('wedding_id');

        if ($actual === null) {
            $model->setAttribute('wedding_id', $expected);
        } elseif ($actual !== $expected) {
            throw WeddingContextMismatch::forWrite($expected, is_string($actual) ? $actual : get_debug_type($actual));
        }
    }

    /** La ligne (telle qu'en base) est celle du mariage du contexte ; sans contexte, `MissingWeddingContext`. */
    private static function assertWeddingOwns(Model $model, string $operation): void
    {
        $expected = app(WeddingContext::class)->id();
        $owner = $model->getOriginal('wedding_id') ?? $model->getAttribute('wedding_id');

        if ($owner !== $expected) {
            throw WeddingContextMismatch::forForeignRow($expected, is_string($owner) ? $owner : get_debug_type($owner), $operation);
        }
    }
}
