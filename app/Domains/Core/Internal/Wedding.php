<?php

declare(strict_types=1);

namespace App\Domains\Core\Internal;

use App\Domains\Core\Public\Exceptions\InvalidWeddingSlug;
use App\Domains\Core\Public\Exceptions\WeddingSlugImmutable;
use App\Support\Hosts\Slug;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingRootQueryBuilder;
use Database\Factories\WeddingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * Un mariage = un locataire (S5). Racine du multi-mariages : non scopé (c'est lui qui définit le contexte).
 *
 * Le slug est validé à chaque écriture avec `App\Support\Hosts\Slug`, la même source que la contrainte de la route
 * des sites invités : un mariage créé est toujours joignable. Ce garde est sur le modèle (et non dans une Action
 * ou un formulaire) pour que la factory, le seeder et tinker n'y échappent pas. Le slug est **immuable** après la
 * création : des QR imprimés pointent vers `<slug>.<domaine invités>`, et un slug libéré pourrait être repris par un
 * autre mariage.
 *
 * Limite : seuls `create`/`save`/`update` d'une instance déclenchent ces gardes. Les mises à jour de masse
 * (`Wedding::query()->update()`), `insert`/`upsert` et `saveQuietly()` les contournent ; en base, la contrainte
 * CHECK `weddings_slug_shape` (PostgreSQL) garde au moins la forme. Toute requête directe sur `Wedding` est interdite
 * hors liste blanche (tests/Arch/TenantBypassTest.php, règle `wedding-query`).
 *
 * @property string $id UUIDv7
 * @property string $slug
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['slug'])]
#[UseFactory(WeddingFactory::class)]
class Wedding extends Model
{
    /** @use HasFactory<WeddingFactory> */
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        static::saving(function (self $wedding): void {
            if (! $wedding->isDirty('slug')) {
                return;
            }

            if ($wedding->exists) {
                throw WeddingSlugImmutable::for($wedding->getOriginal('slug'));
            }

            if (! Slug::isValid($wedding->slug)) {
                throw InvalidWeddingSlug::for($wedding->slug);
            }
        });
    }

    /**
     * Requête de base qui refuse de lister les mariages (S5, A1) : une lecture ou une écriture en masse doit désigner un
     * mariage (`slug` ou `id`), voir `WeddingRootQueryBuilder`.
     */
    protected function newBaseQueryBuilder(): QueryBuilder
    {
        $connection = $this->getConnection();

        return new WeddingRootQueryBuilder($connection, $connection->getQueryGrammar(), $connection->getPostProcessor());
    }

    /**
     * Le back-office adresse un mariage par son slug (`/w/{wedding}`), pas par son id : voir ADR 003.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Toute liaison d'un `Wedding` à une route, quel que soit le nom du paramètre, rend **le mariage du contexte**
     * (posé après contrôle d'accès par `ResolveBackOfficeWedding` ou par `ResolveGuestWedding`), jamais le résultat
     * d'une requête sur le slug. Sans contexte : `MissingWeddingContext` (fail-closed). Valeur différente de celle
     * du contexte : null, donc 404.
     *
     * Ne capture aucune application : `app()` désigne celle de la requête, y compris sous Octane.
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $wedding = app(WeddingContext::class)->wedding();

        return is_string($value) && $wedding->getAttribute($field ?? $this->getRouteKeyName()) === $value ? $wedding : null;
    }
}
