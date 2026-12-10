<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/*
 * docker/entrypoint.sh (ADR 003) : exécuté dans un dossier jetable avec un faux `php` qui trace ses appels.
 * Le vrai `php artisan hosts:check` est couvert par HostConfigurationGuardTest.
 */

function runEntrypoint(array $env, int $hostsCheckExit = 0, int $healthCheckExit = 0): array
{
    $dir = sys_get_temp_dir().'/entrypoint-'.bin2hex(random_bytes(4));
    File::makeDirectory("{$dir}/bin", 0755, true);
    File::makeDirectory("{$dir}/app", 0755, true);

    File::put("{$dir}/bin/php", "#!/bin/sh\necho \"php \$*\" >> \"{$dir}/calls\"\n[ \"\$2\" = \"hosts:check\" ] && exit {$hostsCheckExit}\n[ \"\$2\" = \"health:check\" ] && exit {$healthCheckExit}\nexit 0\n");
    chmod("{$dir}/bin/php", 0755);
    File::put("{$dir}/entrypoint.sh", str_replace('cd /app', "cd {$dir}/app", File::get(base_path('docker/entrypoint.sh'))));

    $result = Process::env(array_merge(['PATH' => "{$dir}/bin:/usr/bin:/bin"], $env))
        ->run(['/bin/sh', "{$dir}/entrypoint.sh", '/bin/sh', '-c', 'echo started']);

    $calls = File::exists("{$dir}/calls") ? trim(File::get("{$dir}/calls")) : '';
    File::deleteDirectory($dir);

    return [$result->exitCode(), $result->output(), $result->errorOutput(), $calls];
}

it('runs hosts:check before starting in production, for every role', function (): void {
    [$code, $out, , $calls] = runEntrypoint(['APP_ENV' => 'production']);

    expect($code)->toBe(0)->and($out)->toContain('started')
        ->and(strpos($calls, 'hosts:check'))->toBeLessThan(strpos($calls, 'optimize'));
});

it('refuses to start when hosts:check fails', function (): void {
    [$code, $out] = runEntrypoint(['APP_ENV' => 'staging'], hostsCheckExit: 1);

    expect($code)->not->toBe(0)->and($out)->not->toContain('started');
});

it('does not run hosts:check in local and testing', function (string $env): void {
    [$code, $out, , $calls] = runEntrypoint(['APP_ENV' => $env], hostsCheckExit: 1);

    expect($code)->toBe(0)->and($out)->toContain('started')->and($calls)->not->toContain('hosts:check');
})->with(['local', 'testing']);

it('refuses a development environment in the production image', function (string $env): void {
    [$code, $out, $err] = runEntrypoint(['APP_ENV' => $env, 'IMAGE_TARGET' => 'prod']);

    expect($code)->toBe(1)->and($out)->not->toContain('started')->and($err)->toContain('APP_ENV');
})->with(['local', 'testing']);

it('lets the production image start in production', function (): void {
    [$code, $out] = runEntrypoint(['APP_ENV' => 'production', 'IMAGE_TARGET' => 'prod']);

    expect($code)->toBe(0)->and($out)->toContain('started');
});

it('runs health:check in every environment, local included (S13)', function (string $env): void {
    [$code, $out, , $calls] = runEntrypoint(['APP_ENV' => $env]);

    expect($code)->toBe(0)->and($out)->toContain('started')->and($calls)->toContain('health:check');
})->with(['local', 'testing', 'production']);

it('refuses to start without a valid health key', function (string $env): void {
    [$code, $out] = runEntrypoint(['APP_ENV' => $env], healthCheckExit: 1);

    expect($code)->not->toBe(0)->and($out)->not->toContain('started');
})->with(['local', 'production']);

it('runs health:check before migrate, and migrates nothing when the key is invalid', function (): void {
    [, , , $calls] = runEntrypoint(['APP_ENV' => 'local', 'RUN_MIGRATIONS' => 'true']);

    expect(strpos($calls, 'health:check'))->toBeLessThan(strpos($calls, 'migrate'));

    [, , , $callsOnFailure] = runEntrypoint(['APP_ENV' => 'local', 'RUN_MIGRATIONS' => 'true'], healthCheckExit: 1);

    expect($callsOnFailure)->toContain('health:check')->not->toContain('migrate');
});
