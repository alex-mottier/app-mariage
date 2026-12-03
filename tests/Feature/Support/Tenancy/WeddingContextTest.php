<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingContextMismatch;

it('fails closed when no wedding is set', function (): void {
    $context = app(WeddingContext::class);

    expect($context->has())->toBeFalse()
        ->and(fn () => $context->wedding())->toThrow(MissingWeddingContext::class)
        ->and(fn () => $context->id())->toThrow(MissingWeddingContext::class);
});

it('holds the wedding once set, and forgets it on clear', function (): void {
    $wedding = Wedding::factory()->create();
    $context = app(WeddingContext::class);

    $context->set($wedding);

    expect($context->has())->toBeTrue()
        ->and($context->id())->toBe($wedding->id)
        ->and($context->wedding()->is($wedding))->toBeTrue();

    $context->clear();

    expect($context->has())->toBeFalse();
});

it('is bound as scoped: Octane resets it for every request', function (): void {
    $wedding = Wedding::factory()->create();

    $first = app(WeddingContext::class);
    $first->set($wedding);

    expect(app(WeddingContext::class))->toBe($first);

    // C'est ce que fait Octane entre deux requêtes (et entre deux jobs).
    app()->forgetScopedInstances();

    $second = app(WeddingContext::class);

    expect($second)->not->toBe($first)
        ->and($second->has())->toBeFalse();
});

it('holds no static state', function (): void {
    $statics = array_filter(
        (new ReflectionClass(WeddingContext::class))->getProperties(),
        fn (ReflectionProperty $property): bool => $property->isStatic(),
    );

    expect($statics)->toBe([]);
});

it('runs a callback in another wedding and restores the previous context, even on failure', function (): void {
    [$a, $b] = Wedding::factory()->count(2)->create();
    $context = app(WeddingContext::class);
    $context->set($a);

    $seen = $context->run($b, fn (): string => $context->id());

    expect($seen)->toBe($b->id)
        ->and($context->id())->toBe($a->id);

    try {
        $context->run($b, fn () => throw new RuntimeException('boom'));
    } catch (RuntimeException) {
    }

    expect($context->id())->toBe($a->id);
});

it('leaves no context behind after a run that started without one', function (): void {
    $context = app(WeddingContext::class);

    $context->run(Wedding::factory()->create(), fn () => null);

    expect($context->has())->toBeFalse();
});

it('refuses to replace the wedding of the context, but accepts the same one again', function (): void {
    [$a, $b] = Wedding::factory()->count(2)->create();
    $context = app(WeddingContext::class);

    $context->set($a);
    $context->set($a);

    expect(fn () => $context->set($b))->toThrow(WeddingContextMismatch::class)
        ->and($context->id())->toBe($a->id);

    $context->clear();
    $context->set($b);

    expect($context->id())->toBe($b->id);
});
