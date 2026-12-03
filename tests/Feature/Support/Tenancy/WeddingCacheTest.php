<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\InvalidWeddingCacheTtl;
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
        expect($this->cache->key('home'))->toBe("w:{$this->a->id}:v1:home");

        $this->cache->put('home', 'page A', 60);
    });

    expect(Cache::get("w:{$this->a->id}:v1:home"))->toBe('page A');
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
        'flush' => $cache->flush(),
        'has' => $cache->has('k'),
        'forget' => $cache->forget('k'),
        'remember' => $cache->remember('k', 60, fn () => 'v'),
    })->toThrow(MissingWeddingContext::class);
})->with(['key', 'get', 'put', 'has', 'forget', 'remember', 'flush']);

it('rejects a name that is empty or would not stay a plain key', function (string $name): void {
    $this->context->run($this->a, fn () => expect(fn () => $this->cache->key($name))->toThrow(InvalidWeddingKey::class));
})->with(['', ' ', "a\nb", 'a b', 'a{b}', 'a@b', 'a/b', 'a\\b']);

it('cannot be pointed at another wedding by its name', function (): void {
    $this->context->run($this->b, fn () => $this->cache->put('secret', 'B', 60));

    // Même en nommant la clé d'un autre mariage : le préfixe du contexte est ajouté devant, toujours.
    $stolen = $this->context->run($this->a, fn () => $this->cache->get("w:{$this->b->id}:secret"));

    expect($stolen)->toBeNull();
});

it('requires a duration between one second and seven days', function (mixed $ttl): void {
    $this->context->run($this->a, function () use ($ttl): void {
        expect(fn () => $this->cache->put('k', 'v', $ttl))->toThrow(InvalidWeddingCacheTtl::class)
            ->and(fn () => $this->cache->remember('k', $ttl, fn () => 'v'))->toThrow(InvalidWeddingCacheTtl::class)
            ->and(Cache::has($this->cache->key('k')))->toBeFalse();
    });
})->with([
    'zero' => 0,
    'negative' => -5,
    'eight days' => 8 * 86_400,
    'a date in the past' => fn () => now()->subMinute(),
    'a date too far' => fn () => now()->addDays(30),
    'a long interval' => new DateInterval('P30D'),
]);

it('has no way to store without an expiry', function (): void {
    $put = new ReflectionMethod(WeddingCache::class, 'put');
    $remember = new ReflectionMethod(WeddingCache::class, 'remember');

    expect((string) $put->getParameters()[2]->getType())->not->toContain('null')
        ->and((string) $remember->getParameters()[1]->getType())->not->toContain('null')
        ->and(method_exists(WeddingCache::class, 'forever'))->toBeFalse();
});

it('accepts a date, an interval or seconds within the limit', function (): void {
    $this->context->run($this->a, function (): void {
        expect($this->cache->put('s', 1, 60))->toBeTrue()
            ->and($this->cache->put('d', 2, now()->addHour()))->toBeTrue()
            ->and($this->cache->put('i', 3, new DateInterval('PT30M')))->toBeTrue()
            ->and($this->cache->put('max', 4, WeddingCache::MAX_TTL))->toBeTrue()
            ->and([$this->cache->get('s'), $this->cache->get('d'), $this->cache->get('i'), $this->cache->get('max')])->toBe([1, 2, 3, 4]);
    });
});

it('flushes the cache of one wedding only, whatever the store', function (): void {
    $this->context->run($this->a, fn () => $this->cache->put('theme', 'A', 60));
    $this->context->run($this->b, fn () => $this->cache->put('theme', 'B', 60));

    $this->context->run($this->a, fn () => $this->cache->flush());

    expect($this->context->run($this->a, fn () => $this->cache->get('theme')))->toBeNull()
        ->and($this->context->run($this->b, fn () => $this->cache->get('theme')))->toBe('B')
        ->and($this->context->run($this->a, fn () => $this->cache->key('theme')))->toBe("w:{$this->a->id}:v2:theme");

    // Le cache reste utilisable après la purge.
    $this->context->run($this->a, fn () => $this->cache->put('theme', 'A2', 60));

    expect($this->context->run($this->a, fn () => $this->cache->get('theme')))->toBe('A2');
});

it('flushes on the database store too, which cannot delete by prefix', function (): void {
    config(['cache.default' => 'database']);
    Cache::purge();
    $this->context->run($this->a, fn () => $this->cache->put('k', 'v', 60));

    $this->context->run($this->a, fn () => $this->cache->flush());

    expect($this->context->run($this->a, fn () => $this->cache->has('k')))->toBeFalse();
});

it('reads a version counter returned as text, like Redis does after an increment', function (): void {
    $this->context->run($this->a, function (): void {
        Cache::forever("w:{$this->a->id}:version", '2');

        expect($this->cache->key('theme'))->toBe("w:{$this->a->id}:v2:theme");

        $this->cache->flush();

        expect($this->cache->key('theme'))->toBe("w:{$this->a->id}:v3:theme");
    });
});

it('falls back to version 1 on a corrupt counter', function (mixed $corrupt): void {
    $this->context->run($this->a, function () use ($corrupt): void {
        Cache::forever("w:{$this->a->id}:version", $corrupt);

        expect($this->cache->key('theme'))->toBe("w:{$this->a->id}:v1:theme");
    });
})->with(['text' => 'abc', 'zero' => '0', 'negative' => -3]);
