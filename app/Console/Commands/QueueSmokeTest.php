<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\QueueSmokeTestJob;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('app:queue-smoke-test')]
#[Description('Dispatch a test job and print its reference (look for it in the worker logs)')]
class QueueSmokeTest extends Command
{
    public function handle(): int
    {
        $reference = (string) Str::uuid7();

        QueueSmokeTestJob::dispatch($reference);

        $this->info("Dispatched queue smoke test job {$reference}");

        return self::SUCCESS;
    }
}
