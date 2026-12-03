<?php

declare(strict_types=1);

use App\Support\Hosts\HostsConfiguration;
use App\Support\Hosts\HostsConfigValidator;
use Illuminate\Support\Facades\Process;

/*
 * Garde de configuration des hôtes (ADR 003, A2) : hors local et testing, chaque requête échoue clairement si les
 * hôtes sont absents, dupliqués, trop proches, ou incohérents avec APP_URL.
 */

function validHosts(array $override = []): array
{
    return array_merge([
        'app' => 'app.mariage.example',
        'admin' => 'admin.mariage.example',
        'guest_domain' => 'invites.example',
        'app_explicit' => true,
    ], $override);
}

it('accepts a coherent configuration', function (): void {
    expect(HostsConfigValidator::problems(validHosts(), 'https://app.mariage.example'))->toBe([]);
});

it('rejects each incoherent configuration', function (array $override, string $appUrl, string $expected): void {
    $problems = implode(' | ', HostsConfigValidator::problems(validHosts($override), $appUrl));

    expect($problems)->toContain($expected);
})->with([
    'APP_HOST empty' => [['app_explicit' => false], 'https://app.mariage.example', 'APP_HOST est vide'],
    'ADMIN_HOST empty' => [['admin' => null], 'https://app.mariage.example', 'ADMIN_HOST est vide'],
    'GUEST_DOMAIN empty' => [['guest_domain' => null], 'https://app.mariage.example', 'GUEST_DOMAIN est vide'],
    'app = admin' => [['admin' => 'app.mariage.example'], 'https://app.mariage.example', 'ADMIN_HOST est identique à APP_HOST'],
    'guest = app' => [['guest_domain' => 'app.mariage.example'], 'https://app.mariage.example', 'GUEST_DOMAIN est identique à APP_HOST'],
    'guest under the back-office domain' => [['guest_domain' => 'invites.mariage.example'], 'https://app.mariage.example', 'même domaine enregistrable que APP_HOST'],
    'guest is the back-office registrable domain' => [['guest_domain' => 'mariage.example'], 'https://app.mariage.example', 'même domaine enregistrable'],
    'guest shares the admin domain only' => [['admin' => 'admin.invites.example'], 'https://app.mariage.example', 'même domaine enregistrable que ADMIN_HOST'],
    'APP_URL other host' => [[], 'https://autre.example', "diffère d'APP_HOST"],
    'APP_URL without host' => [[], 'pas-une-url', "diffère d'APP_HOST"],
    'APP_URL in http' => [[], 'http://app.mariage.example', 'https'],
]);

it('handles two-level public suffixes when computing the registrable domain', function (): void {
    expect(HostsConfigValidator::registrableDomain('app.mariage.co.uk'))->toBe('mariage.co.uk')
        ->and(HostsConfigValidator::registrableDomain('app.mariage.ch'))->toBe('mariage.ch')
        ->and(HostsConfigValidator::registrableDomain('app.mariage.localhost'))->toBe('mariage.localhost')
        ->and(HostsConfigValidator::registrableDomain('localhost'))->toBe('localhost');

    $problems = HostsConfigValidator::problems(validHosts(['app' => 'app.mariage.co.uk', 'admin' => 'admin.mariage.co.uk', 'guest_domain' => 'invites.mariage.co.uk']), 'https://app.mariage.co.uk');
    expect(implode(' | ', $problems))->toContain('même domaine enregistrable');

    expect(HostsConfigValidator::problems(validHosts(['app' => 'app.mariage.co.uk', 'admin' => 'admin.mariage.co.uk', 'guest_domain' => 'invites.co.uk']), 'https://app.mariage.co.uk'))->toBe([]);
});

it('accepts the local development hosts', function (): void {
    expect(HostsConfigValidator::problems(
        validHosts(['app' => 'app.mariage.localhost', 'admin' => 'admin.mariage.localhost', 'guest_domain' => 'invites.localhost']),
        'https://app.mariage.localhost:8443',
    ))->toBe([]);
});

describe('middleware', function (): void {
    it('fails every request with a clear error outside local and testing when the configuration is invalid', function (string $env): void {
        $this->app['env'] = $env;
        config(['hosts.guest_domain' => 'invites.'.config('hosts.app')]);

        $this->withoutExceptionHandling();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Configuration des hôtes invalide');

        $this->get('https://'.config('hosts.app').'/up');
    })->with(['production', 'staging']);

    it('also guards the health check, so a bad deployment is visibly unhealthy', function (): void {
        $this->app['env'] = 'production';
        config(['hosts.admin' => null]);

        $this->get('https://'.config('hosts.app').'/up')->assertStatus(500);
    });

    it('does not guard local and testing, so artisan, CI and development keep working', function (string $env): void {
        $this->app['env'] = $env;
        config(['hosts.admin' => null]);

        $this->get('https://'.config('hosts.app').'/up')->assertOk();
    })->with(['local', 'testing']);

    it('lets a valid production configuration through', function (): void {
        $this->app['env'] = 'production';
        config([
            'hosts.app' => 'app.mariage.example',
            'hosts.app_explicit' => true,
            'hosts.admin' => 'admin.mariage.example',
            'hosts.guest_domain' => 'invites.example',
            'app.url' => 'https://app.mariage.example',
        ]);

        $this->get('https://app.mariage.example/up')->assertOk();
    });
});

describe('hosts:check command', function (): void {
    beforeEach(function (): void {
        config([
            'hosts.app' => 'app.mariage.example',
            'hosts.app_explicit' => true,
            'hosts.admin' => 'admin.mariage.example',
            'hosts.guest_domain' => 'invites.example',
            'app.url' => 'https://app.mariage.example',
        ]);
    });

    it('succeeds on a valid configuration', function (): void {
        $this->artisan('hosts:check')->expectsOutputToContain('valid')->assertExitCode(0);
    });

    it('fails with a non-zero exit code and the same message as the HTTP guard', function (array $config, string $expected): void {
        config($config);

        $this->artisan('hosts:check')->expectsOutputToContain($expected)->assertExitCode(1);
    })->with([
        'GUEST_DOMAIN empty' => [['hosts.guest_domain' => null], 'GUEST_DOMAIN est vide'],
        'ADMIN_HOST empty' => [['hosts.admin' => null], 'ADMIN_HOST est vide'],
        'guest under the back-office domain' => [['hosts.guest_domain' => 'invites.mariage.example'], 'même domaine enregistrable'],
        'APP_URL mismatch' => [['app.url' => 'https://autre.example'], "diffère d'APP_HOST"],
        'APP_URL in http' => [['app.url' => 'http://app.mariage.example'], 'https'],
    ]);

    it('applies whatever the environment, since it is an explicit command', function (): void {
        $this->app['env'] = 'local';
        config(['hosts.admin' => null]);

        $this->artisan('hosts:check')->assertExitCode(1);
    });

    it('shares its logic with the HTTP guard: same problems, same message', function (): void {
        config(['hosts.admin' => null]);
        $this->app['env'] = 'production';

        $message = HostsConfiguration::message(HostsConfiguration::problems());

        $this->withoutExceptionHandling();
        $this->expectExceptionMessage($message);

        $this->get('https://app.mariage.example/up');
    });
});

it('lowercases hosts from the environment', function (): void {
    $result = Process::path(base_path())
        ->env(['APP_HOST' => 'App.Mariage.CH', 'ADMIN_HOST' => 'Admin.Mariage.CH.', 'GUEST_DOMAIN' => 'Invites-Mariage.CH'])
        ->run([PHP_BINARY, 'artisan', 'tinker', '--execute', 'echo json_encode(config("hosts"));'])
        ->throw();

    $hosts = json_decode(trim($result->output()), true, flags: JSON_THROW_ON_ERROR);

    expect($hosts['app'])->toBe('app.mariage.ch')
        ->and($hosts['admin'])->toBe('admin.mariage.ch')
        ->and($hosts['guest_domain'])->toBe('invites-mariage.ch');
});
