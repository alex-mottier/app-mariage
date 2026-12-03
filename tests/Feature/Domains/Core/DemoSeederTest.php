<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use Database\Seeders\DatabaseSeeder;

it('seeds the demo wedding, idempotently', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Wedding::query()->where('slug', 'demo')->count())->toBe(1);
});
