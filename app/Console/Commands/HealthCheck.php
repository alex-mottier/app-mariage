<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Crypto\HealthEncrypter;
use App\Support\Crypto\HealthKeyException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('health:check')]
#[Description('Verify the health data key (HEALTH_KEY, distinct from APP_KEY); exit code 1 if missing or invalid')]
class HealthCheck extends Command
{
    public function handle(): int
    {
        try {
            HealthEncrypter::fromConfig();
        } catch (HealthKeyException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Health key is valid.');

        return self::SUCCESS;
    }
}
