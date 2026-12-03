<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Domains\Core\Public\Exceptions\InvalidWeddingSlug;
use App\Domains\Core\Public\Exceptions\WeddingSlugImmutable;
use App\Support\Hosts\Slug;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Tenancy\WeddingRows;

it('creates a wedding with a UUIDv7 id and a valid slug', function (): void {
    $wedding = Wedding::factory()->create(['slug' => 'marie-et-paul-2027']);

    expect($wedding->id)->toBeString()
        ->and(Str::isUuid($wedding->id, 7))->toBeTrue()
        ->and($wedding->fresh()?->slug)->toBe('marie-et-paul-2027');
});

it('refuses every reserved name, the same list as the guest route', function (string $reserved): void {
    expect(fn () => Wedding::factory()->create(['slug' => $reserved]))->toThrow(InvalidWeddingSlug::class);
    expect(WeddingRows::count())->toBe(0);
})->with(Slug::RESERVED);

it('refuses xn-- slugs and other shapes the guest route does not serve', function (string $slug): void {
    expect(fn () => Wedding::factory()->create(['slug' => $slug]))->toThrow(InvalidWeddingSlug::class);
})->with([
    'punycode' => 'xn--mnchen-3ya',
    'punycode short' => 'xn--a',
    'double hyphen at 3-4' => 'ab--cd',
    'uppercase' => 'Demo',
    'leading hyphen' => '-demo',
    'trailing hyphen' => 'demo-',
    'underscore' => 'de_mo',
    'dot' => 'a.b',
    'empty' => '',
    'too long (64)' => str_repeat('a', 64),
    'space' => 'de mo',
]);

it('never changes the slug after creation, whatever its new value', function (string $new): void {
    $wedding = Wedding::factory()->create(['slug' => 'demo']);

    expect(fn () => $wedding->update(['slug' => $new]))->toThrow(WeddingSlugImmutable::class)
        ->and($wedding->fresh()?->slug)->toBe('demo');
})->with(['a valid one' => 'autre', 'a reserved one' => 'www', 'same name, other case' => 'Demo']);

it('lets other attributes change, and a save without change pass', function (): void {
    $wedding = Wedding::factory()->create(['slug' => 'demo']);

    $wedding->touch();
    $wedding->slug = 'demo';

    expect($wedding->save())->toBeTrue();
});

it('refuses a malformed slug at the database level, even when the model guard is bypassed', function (string $slug): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('CHECK constraint on the slug shape: PostgreSQL only (SQLite is used for tests, not for data).');
    }

    expect(fn () => DB::table('weddings')->insert(['id' => (string) Str::uuid7(), 'slug' => $slug]))
        ->toThrow(QueryException::class);
})->with(['uppercase' => 'Bravo', 'leading hyphen' => '-a', 'trailing hyphen' => 'a-', 'underscore' => 'a_b', 'empty' => '', 'too long' => str_repeat('a', 64)]);

it('accepts what the guest route accepts', function (string $slug): void {
    expect(Slug::isValid($slug))->toBeTrue()
        ->and(Wedding::factory()->create(['slug' => $slug])->slug)->toBe($slug);
})->with(['demo', 'a', 'marie-et-paul-2027', str_repeat('a', 63), 'a1', 'xn']);

it('keeps slugs unique', function (): void {
    Wedding::factory()->create(['slug' => 'demo']);

    expect(fn () => Wedding::factory()->create(['slug' => 'demo']))->toThrow(UniqueConstraintViolationException::class);
});
