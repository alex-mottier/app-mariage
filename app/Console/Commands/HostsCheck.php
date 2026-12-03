<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Hosts\HostsConfiguration;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hosts:check')]
#[Description('Verify the host configuration (APP_HOST, ADMIN_HOST, GUEST_DOMAIN, APP_URL); exit code 1 if invalid')]
class HostsCheck extends Command
{
    public function handle(): int
    {
        $problems = HostsConfiguration::problems();

        if ($problems !== []) {
            $this->error(HostsConfiguration::message($problems));

            return self::FAILURE;
        }

        $this->info('Host configuration is valid.');

        return self::SUCCESS;
    }
}
