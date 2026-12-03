<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\WeddingContext;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;
use Throwable;

/**
 * Helper de test A/B : deux mariages, une ligne de chaque côté, et le rejeu d'une attaque de A vers B (S5).
 *
 * Règle (CLAUDE.md) : **toute PR marquée security** prouve son isolation avec ce helper. Usage :
 *
 *     $ab = TenantAB::fresh();                                   // mariages `alpha` et `bravo`
 *     $ab->seed(fn (string $label) => Note::create(['body' => $label]));   // une ligne par mariage
 *     $ab->attackFromA(fn (TenantAB $ab) => Note::query()->insert([... 'wedding_id' => $ab->b->id]));
 *     // l'attaque a-t-elle levé ? `$ab->thrown`. Les lignes de B sont-elles intactes ? vérifié automatiquement :
 *     // `attackFromA()` échoue si une ligne de B a changé, disparu, ou si A a gagné une ligne de B.
 *
 * L'attaque s'exécute dans le contexte de A, avec `$ab->victims()` : les lignes de B, chargées **sans** scope par
 * `seed()` (comme un `unserialize` de job ou une liaison de route) : c'est ce que l'attaquant tient en main.
 */
final class TenantAB
{
    /** @var list<array{model: class-string<Model>, a: Model, b: Model, snapshot: array<string, mixed>}> */
    private array $seeded = [];

    /** Ce que la dernière attaque a levé (null : elle a été exécutée sans erreur). */
    public ?Throwable $thrown = null;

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
        $a = $this->inA(fn (): Model => $create('A'));
        $b = $this->inB(fn (): Model => $create('B'));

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
        $this->context->clear();
        $this->context->set($this->a);

        try {
            $attack($this);
        } catch (Throwable $exception) {
            $this->thrown = $exception;
        } finally {
            $this->context->clear();
        }

        $this->assertBIntact();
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
