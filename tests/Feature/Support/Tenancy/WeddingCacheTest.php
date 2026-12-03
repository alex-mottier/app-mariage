<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\InvalidWeddingKey;
use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\WeddingCache;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Support\Facades\Cache;

/*
 * Cache par mariage (S5, S6) : toute clé est `w:{id}:{nom}`, l'id vient du contexte, sans contexte rien n'est lu
 * ni écrit.
 */

beforeEach(function (): void {
    $this->a = Wedding::factory()->create();
    $this->b = Wedding::factory()->create();
    $this->context = app(WeddingContext::class);
    $this->cache = new WeddingCache;
});

it('prefixes every key with the wedding of the context', function (): void {
    $this->context->run($this->a, function (): void {
        expect($this->cache->key('home'))->toBe("w:{$this->a->id}:home");

        $this->cache->put('home', 'page A', 60);
    });

    expect(Cache::get("w:{$this->a->id}:home"))->toBe('page A');
});

it('keeps two weddings apart under the same name', function (): void {
    $this->context->run($this->a, fn () => $this->cache->put('theme', 'A', 60));
    $this->context->run($this->b, fn () => $this->cache->put('theme', 'B', 60));

    expect($this->context->run($this->a, fn () => $this->cache->get('theme')))->toBe('A')
        ->and($this->context->run($this->b, fn () => $this->cache->get('theme')))->toBe('B');

    $this->context->run($this->a, fn () => $this->cache->forget('theme'));

    expect($this->context->run($this->a, fn () => $this->cache->has('theme')))->toBeFalse()
        ->and($this->context->run($this->b, fn () => $this->cache->has('theme')))->toBeTrue();
});

it('remembers a value per wedding', function (): void {
    $calls = 0;
    $compute = function () use (&$calls): string {
        $calls++;

        return 'computed for '.app(WeddingContext::class)->wedding()->id;
    };

    $first = $this->context->run($this->a, fn () => $this->cache->remember('k', 60, $compute));
    $again = $this->context->run($this->a, fn () => $this->cache->remember('k', 60, $compute));
    $other = $this->context->run($this->b, fn () => $this->cache->remember('k', 60, $compute));

    expect($first)->toBe("computed for {$this->a->id}")
        ->and($again)->toBe($first)
        ->and($other)->toBe("computed for {$this->b->id}")
        ->and($calls)->toBe(2);
});

it('fails closed without a wedding context, for every operation', function (string $operation): void {
    $cache = $this->cache;

    expect(fn () => match ($operation) {
        'key' => $cache->key('k'),
        'get' => $cache->get('k'),
        'put' => $cache->put('k', 'v', 60),
        'has' => $cache->has('k'),
        'forget' => $cache->forget('k'),
        'remember' => $cache->remember('k', 60, fn () => 'v'),
    })->toThrow(MissingWeddingContext::class);
})->with(['key', 'get', 'put', 'has', 'forget', 'remember']);

it('rejects a name that is empty or would not stay a plain key', function (string $name): void {
    $this->context->run($this->a, fn () => expect(fn () => $this->cache->key($name))->toThrow(InvalidWeddingKey::class));
})->with(['', ' ', "a\nb", 'a b', 'a{b}', 'a@b', 'a/b', 'a\\b']);

it('cannot be pointed at another wedding by its name', function (): void {
    $this->context->run($this->b, fn () => $this->cache->put('secret', 'B', 60));

    // Même en nommant la clé d'un autre mariage : le préfixe du contexte est ajouté devant, toujours.
    $stolen = $this->context->run($this->a, fn () => $this->cache->get("w:{$this->b->id}:secret"));

    expect($stolen)->toBeNull();
});
