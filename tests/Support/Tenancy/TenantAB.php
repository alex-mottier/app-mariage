<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\WeddingContext;
use Closure;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;
use Throwable;

/**
 * Helper de test A/B : deux mariages, une ligne de chaque côté, et le rejeu d'une attaque de A vers B (S5).
 *
 * Règle (CLAUDE.md) : **toute PR marquée security** prouve son isolation avec ce helper, par `assertBlocked()` ou
 * `attackFromA()`. Usage :
 *
 *     $ab = TenantAB::fresh();                                   // mariages `alpha` et `bravo`
 *     $ab->seed(fn (string $label) => Note::create(['body' => $label]));   // une ligne par mariage
 *     $ab->assertBlocked(fn (TenantAB $ab) => Note::query()->addSelect([...])->get(), UnscopedWeddingQuery::class);
 *
 * - `$label` vaut `A` pour A et un **marqueur unique** (`B-1a2b3c4d`) pour B : mettez-le dans une colonne texte lue.
 * - L'attaque s'exécute dans le contexte de A, avec `$ab->victims()` : les lignes de B, chargées **sans** scope.
 * - Après l'attaque, le helper échoue si : une ligne de B a changé ou disparu, A a gagné une ligne de B, ou **la valeur
 *   renvoyée par l'attaque contient un marqueur, un id ou le mariage de B** (inspectée en profondeur : modèles, relations,
 *   collections, tableaux, objets, générateurs). Une fuite en lecture ne peut donc pas passer au vert.
 * - `assertBlocked($attack, $exception)` : l'attaque doit lever `$exception` (obligatoire pour un oracle booléen, où
 *   aucune donnée ne sort) ; sans classe, elle doit lever ou ne rien rendre de B.
 */
final class TenantAB
{
    /** @var list<array{model: class-string<Model>, a: Model, b: Model, snapshot: array<string, mixed>}> */
    private array $seeded = [];

    /** Ce que la dernière attaque a levé (null : elle a été exécutée sans erreur). */
    public ?Throwable $thrown = null;

    /** Ce que la dernière attaque a rendu. */
    public mixed $returned = null;

    /** @var list<string> */
    private array $markers = [];

    private function __construct(
        public readonly Wedding $a,
        public readonly Wedding $b,
        private readonly WeddingContext $context,
    ) {}

    public static function fresh(): self
    {
        return new self(
            Wedding::factory()->create(['slug' => 'alpha']),
            Wedding::factory()->create(['slug' => 'bravo']),
            app(WeddingContext::class),
        );
    }

    /**
     * Crée une ligne dans chaque mariage (`$create` reçoit « A » ou « B » et rend le modèle créé).
     *
     * @template TModel of Model
     *
     * @param  Closure(string): TModel  $create
     * @return array{TModel, TModel}
     */
    public function seed(Closure $create): array
    {
        $label = 'B-'.bin2hex(random_bytes(4));
        $a = $this->inA(fn (): Model => $create('A'));
        $b = $this->inB(fn (): Model => $create($label));

        $this->markers = array_values(array_unique([...$this->markers, $label, $this->keyOf($b), $this->b->id, $this->b->slug]));

        $this->seeded[] = ['model' => $b::class, 'a' => $a, 'b' => $b, 'snapshot' => $this->snapshotOfB($b)];

        return [$a, $b];
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function inA(Closure $callback): mixed
    {
        return $this->context->run($this->a, $callback);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function inB(Closure $callback): mixed
    {
        return $this->context->run($this->b, $callback);
    }

    /** Pose A comme mariage courant du test (pour les sondes qui n'ont pas besoin de `attackFromA`). */
    public function actAsA(): void
    {
        $this->context->clear();
        $this->context->set($this->a);
    }

    /**
     * Les lignes de B semées, rechargées **sans** scope (ce que tient un attaquant qui a la clé primaire de B).
     *
     * @return list<Model>
     */
    public function victims(): array
    {
        return array_map(
            fn (array $seeded): Model => $this->loadUnscoped($seeded['model'], $this->keyOf($seeded['b'])),
            $this->seeded,
        );
    }

    /**
     * Rejoue `$attack` depuis A contre B, puis vérifie que B n'a rien perdu ni changé et que A n'a rien volé.
     * L'exception levée par l'attaque (le cas attendu) est gardée dans `$thrown`.
     *
     * @param  Closure(self): mixed  $attack
     */
    public function attackFromA(Closure $attack): void
    {
        $this->thrown = null;
        $this->returned = null;
        $this->context->clear();
        $this->context->set($this->a);

        try {
            $this->returned = $attack($this);
            $this->returned = $this->materialize($this->returned);
        } catch (Throwable $exception) {
            $this->thrown = $exception;
        } finally {
            $this->context->clear();
        }

        $this->assertBIntact();
        $this->assertNoLeak($this->returned);
    }

    /**
     * L'attaque est rejouée depuis A ; elle doit lever `$exception` si elle est donnée, sinon lever ou ne rien rendre de B.
     * Dans tous les cas : B intact, aucune donnée de B dans la valeur rendue.
     *
     * @param  Closure(self): mixed  $attack
     * @param  class-string<Throwable>|null  $exception
     */
    public function assertBlocked(Closure $attack, ?string $exception = null): void
    {
        $this->attackFromA($attack);

        if ($exception !== null) {
            Assert::assertInstanceOf(
                $exception,
                $this->thrown,
                'The attack was not refused: '.($this->thrown === null ? 'no exception, returned '.$this->describe($this->returned) : $this->thrown::class.': '.$this->thrown->getMessage()),
            );
        }
    }

    /** Échoue si `$value` (en profondeur) contient un marqueur, l'id ou le slug de B. */
    public function assertNoLeak(mixed $value): void
    {
        $text = $this->flatten($value);

        foreach ($this->markers as $marker) {
            Assert::assertStringNotContainsString($marker, $text, "Data of B leaked into the value returned by the attack ({$marker}).");
        }
    }

    /** Les générateurs et requêtes paresseuses sont consommés : une fuite ne peut pas se cacher derrière. */
    private function materialize(mixed $value): mixed
    {
        return $value instanceof \Traversable ? iterator_to_array($value) : $value;
    }

    private function describe(mixed $value): string
    {
        return mb_substr($this->flatten($value), 0, 200);
    }

    /**
     * Texte de tout ce que contient `$value`, clés comprises. Limite de profondeur et objets déjà vus : pas de boucle.
     *
     * @param  array<int, true>  $seen
     */
    private function flatten(mixed $value, int $depth = 0, array &$seen = []): string
    {
        if ($depth > 12 || $value === null || $value instanceof Closure) {
            return '';
        }

        if (is_scalar($value)) {
            return (string) $value.' ';
        }

        if (is_array($value)) {
            $text = '';

            foreach ($value as $key => $item) {
                $text .= $key.' '.$this->flatten($item, $depth + 1, $seen);
            }

            return $text;
        }

        if (! is_object($value) || isset($seen[spl_object_id($value)])) {
            return '';
        }

        $seen[spl_object_id($value)] = true;

        if ($value instanceof Model) {
            return $this->flatten($value->getAttributes(), $depth + 1, $seen).$this->flatten($value->getRelations(), $depth + 1, $seen);
        }

        if ($value instanceof \Traversable) {
            return $this->flatten(iterator_to_array($value), $depth + 1, $seen);
        }

        if ($value instanceof Arrayable) {
            return $this->flatten($value->toArray(), $depth + 1, $seen);
        }

        return $this->flatten(get_object_vars($value), $depth + 1, $seen);
    }

    /** Une attaque qui n'échoue pas et ne change rien (requête bornée) est aussi une réussite de l'isolation. */
    public function assertBIntact(): void
    {
        foreach ($this->seeded as $seeded) {
            $current = $this->inB(fn (): ?Model => $this->find($seeded['model'], $seeded['b']));

            Assert::assertNotNull($current, 'A row of B disappeared or was moved out of B.');
            Assert::assertSame($seeded['snapshot'], $this->snapshotOfB($current), 'A row of B was modified.');

            Assert::assertNull(
                $this->inA(fn (): ?Model => $this->find($seeded['model'], $seeded['b'])),
                'A row of B became visible in A.',
            );
        }
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function find(string $model, Model $row): ?Model
    {
        $found = $model::query()->whereKey($row->getKey())->first();

        return $found instanceof Model ? $found : null;
    }

    private function keyOf(Model $row): string
    {
        $key = $row->getKey();

        return is_string($key) || is_int($key) ? (string) $key : throw new \LogicException('Unexpected key type.');
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function loadUnscoped(string $model, string $key): Model
    {
        // Lecture directe de la ligne, hors scope : c'est le point de départ de l'attaquant, pas un chemin de l'application.
        $row = (array) DB::table((new $model)->getTable())->where('id', $key)->first();

        return (new $model)->newFromBuilder($row);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotOfB(Model $row): array
    {
        $fresh = $this->inB(fn (): ?Model => $this->find($row::class, $row));

        return $fresh === null ? [] : $fresh->getAttributes();
    }
}
