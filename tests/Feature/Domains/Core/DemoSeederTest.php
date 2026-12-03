<?php

declare(strict_types=1);

use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

it('seeds the demo weddings, idempotently', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    // `autre` : second site invité, exigé par `make check-cookies` (isolation entre deux sites).
    expect(DB::table('weddings')->orderBy('slug')->pluck('slug')->all())->toBe(['autre', 'demo']);
});

it('only seeds fictitious data in local and testing', function (string $environment, bool $allowed): void {
    app()->detectEnvironment(fn (): string => $environment);

    if (! $allowed) {
        expect(fn () => (new DatabaseSeeder)->run())->toThrow(RuntimeException::class);
        expect(DB::table('weddings')->count())->toBe(0);

        return;
    }

    $this->seed(DatabaseSeeder::class);

    expect(DB::table('weddings')->count())->toBe(2);
})->with([
    'local' => ['local', true],
    'testing' => ['testing', true],
    'production' => ['production', false],
    'staging' => ['staging', false],
    'empty' => ['', false],
]);
