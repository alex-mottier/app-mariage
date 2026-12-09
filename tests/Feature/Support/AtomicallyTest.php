<?php

declare(strict_types=1);

use App\Support\Database\Atomically;

it('never hands the database connection to the work', function (): void {
    $received = null;

    (new Atomically)(function (mixed ...$arguments) use (&$received): string {
        $received = $arguments;

        return 'done';
    });

    expect($received)->toBe([]);
});
