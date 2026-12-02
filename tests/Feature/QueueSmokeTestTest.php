<?php

declare(strict_types=1);

use App\Jobs\QueueSmokeTestJob;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

it('dispatches the smoke test job from the command', function () {
    Queue::fake();

    $this->artisan('app:queue-smoke-test')->assertSuccessful();

    Queue::assertPushed(QueueSmokeTestJob::class);
});

it('logs a line carrying its reference when handled', function () {
    Log::shouldReceive('info')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $message === 'queue smoke test job processed'
            && $context['reference'] === 'ref-123');

    (new QueueSmokeTestJob('ref-123'))->handle();
});
