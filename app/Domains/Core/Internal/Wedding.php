<?php

declare(strict_types=1);

namespace App\Domains\Core\Internal;

use App\Domains\Core\Public\Exceptions\InvalidWeddingSlug;
use App\Domains\Core\Public\Exceptions\WeddingSlugImmutable;
use App\Support\Hosts\Slug;
use App\Support\Tenancy\RootQueryBuilder;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingContextMismatch;
use Closure;
use Database\Factories\WeddingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Un mariage = un locataire (S5). Racine du multi-mariages : non scopé (c'est lui qui définit le contexte).
 *
 * Le slug est validé à chaque écriture avec `App\Support\Hosts\Slug`, la même source que la contrainte de la route
 * des sites invités : un mariage créé est toujours joignable. Ce garde est sur le modèle (et non dans une Action
 * ou un formulaire) pour que la factory, le seeder et tinker n'y échappent pas. Le slug est **immuable** après la
 * création : des QR imprimés pointent vers `<slug>.<domaine invités>`, et un slug libéré pourrait être repris par un
 * autre mariage.
 *
 * La requête de base (`RootQueryBuilder`) est une liste d'autorisations : lecture d'un mariage désigné par slug ou id,
 * écriture d'une instance par le modèle ; `Wedding::query()->update()`, `insert`, `upsert`, `from('autre')`, une
 * sous-requête dans `select` sont refusés à l'exécution. `saveQuietly()` contourne encore les gardes du modèle ; en base,
 * la contrainte CHECK `weddings_slug_shape` (PostgreSQL) garde au moins la forme. Toute requête directe sur `Wedding`
 * est interdite hors liste blanche (tests/Arch/TenantBypassTest.php, règle `wedding-query`).
 *
 * @property string $id UUIDv7
 * @property string $slug
 * @property string|null $partner_one
 * @property string|null $partner_two
 * @property Carbon|null $wedding_date
 * @property string|null $venue
 * @property Carbon|null $published_at null = site du mariage non publié (404, comme un slug inconnu)
 * @property Carbon|null $rsvp_deadline dernier jour pour répondre (compris), null = pas de date limite (tâche 32a)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['slug', 'partner_one', 'partner_two', 'wedding_date', 'venue'])]
#[UseFactory(WeddingFactory::class)]
final class Wedding extends Model
{
    /** @use HasFactory<WeddingFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['wedding_date' => 'date', 'published_at' => 'datetime', 'rsvp_deadline' => 'date'];
    }

    /** Ce mariage est celui du contexte (m51 : sujet d'un événement d'audit). Sans contexte, `MissingWeddingContext`. */
    public function belongsToContextWedding(): bool
    {
        return $this->getKey() === app(WeddingContext::class)->id();
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    protected static function booted(): void
    {
        self::saving(function (self $wedding): void {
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
     * La requête de base **précise** que le modèle a reçue pour écrire sa propre ligne (`performInsert()`,
     * `setKeysForSaveQuery()`), jamais une autre : une requête construite pendant un événement (`creating`, `updating`,
     * `deleting`), même sur cette instance, n'est pas celle-là et reste refusée. Vide hors d'une écriture.
     */
    private ?QueryBuilder $authorizedQuery = null;

    /** Requête reçue par `performInsert()`, pas encore autorisée (voir `getAttributesForInsert()`). */
    private ?QueryBuilder $insertQuery = null;

    /**
     * Requête de base qui refuse de lister les mariages (S5, A1, A6) : voir `RootQueryBuilder`. Elle écrit
     * seulement si c'est **la requête autorisée par ce modèle** : l'autorisation n'est pas une méthode du builder (qu'un
     * transfert d'appel atteindrait) mais cet état privé, comparé par identité d'objet. L'autorisation est **à usage
     * unique** (m15) : elle est consommée par la première écriture, donc un listener `created`/`updated` ne la retrouve pas.
     */
    protected function newBaseQueryBuilder(): QueryBuilder
    {
        $connection = $this->getConnection();

        return new RootQueryBuilder($connection, $connection->getQueryGrammar(), $connection->getPostProcessor(), $this->consumeAuthorization(...));
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function performInsert($query)
    {
        // Armée seulement par `getAttributesForInsert()`, après l'événement `creating` (relecture sécurité 18, R1).
        $this->insertQuery = $query->getQuery();

        return $this->writing(function () use ($query): bool {
            try {
                return parent::performInsert($query);
            } finally {
                $this->insertQuery = null;
            }
        });
    }

    /**
     * Appelée par `performInsert()` juste après `creating`, juste avant l'`insert` : c'est là, et pas avant, que la
     * requête reçue est autorisée à écrire (aucun listener de `creating` ne la retrouve armée).
     *
     * @return array<string, mixed>
     */
    protected function getAttributesForInsert()
    {
        $this->authorizedQuery = $this->insertQuery;

        return parent::getAttributesForInsert();
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function performUpdate($query)
    {
        return $this->writing(fn (): bool => parent::performUpdate($query));
    }

    protected function performDeleteOnModel()
    {
        $this->writing(function (): void {
            parent::performDeleteOnModel();
        });
    }

    /**
     * Une instance ne s'écrit que si c'est **le mariage du contexte** : une instance forgée avec l'id d'un autre mariage
     * (`setRawAttributes`, `exists = true`) est refusée, et sans contexte la lecture de l'id lève `MissingWeddingContext`.
     * Appelée juste avant l'`update`/`delete` (donc après les événements `updating`/`deleting`) : c'est la requête reçue
     * ici qui est autorisée à écrire.
     */
    protected function setKeysForSaveQuery($query)
    {
        $expected = app(WeddingContext::class)->id();
        $actual = $this->getKeyForSaveQuery();

        if ($actual !== $expected) {
            throw WeddingContextMismatch::forForeignRow($expected, is_string($actual) ? $actual : get_debug_type($actual), 'write');
        }

        $query->where($this->getKeyName(), '=', $actual);
        $this->authorizedQuery = $query->getQuery();

        return $query;
    }

    private function consumeAuthorization(QueryBuilder $query): bool
    {
        $authorized = $query === $this->authorizedQuery;
        $this->authorizedQuery = null;

        return $authorized;
    }

    /**
     * `increment()` et `decrement()` passent par `setKeysForSaveQuery()` sans `writing()` et ne déclenchent pas `saving` :
     * ils sont enveloppés comme les autres écritures, et le slug (colonne ou `$extra`) reste immuable (m16).
     *
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     * @param  string  $method
     */
    protected function incrementOrDecrement($column, $amount, $extra, $method)
    {
        $this->assertSlugUntouched([$column => true], $extra);

        return $this->writing(fn (): mixed => parent::incrementOrDecrement($column, $amount, $extra, $method));
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    protected function incrementOrDecrementEach(array $columns, array $extra, string $method)
    {
        $this->assertSlugUntouched($columns, $extra);

        return $this->writing(fn (): mixed => parent::incrementOrDecrementEach($columns, $extra, $method));
    }

    /**
     * Aucun `$extra` : la grammaire ignore le préfixe d'une colonne (`weddings.slug`, `x.slug` écrivent `slug`), et
     * aucune colonne de `weddings` ne justifie d'écrire autre chose que le compteur (relecture sécurité 18, R2). Une
     * colonne incrémentée dont le dernier segment est `slug` est refusée aussi.
     *
     * @param  array<array-key, mixed>  $columns
     * @param  array<array-key, mixed>  $extra
     */
    private function assertSlugUntouched(array $columns, array $extra): void
    {
        if (! $this->exists) {
            return;
        }

        foreach (array_keys($columns) as $column) {
            if (is_string($column) && strtolower(Str::afterLast($column, '.')) === 'slug') {
                throw WeddingSlugImmutable::for($this->getOriginal('slug'));
            }
        }

        if ($extra !== []) {
            throw WeddingSlugImmutable::for($this->getOriginal('slug'));
        }
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $write
     * @return TResult
     */
    private function writing(Closure $write): mixed
    {
        try {
            return $write();
        } finally {
            $this->authorizedQuery = null;
        }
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
