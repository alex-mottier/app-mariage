<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Hosts\HostGroup;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/*
 * Tâche 28c (m40, S2) : limite de débit par IP sur tout le groupe invité, 404 compris, et aucune session sur un 404.
 */

function throttleHost(string $slug): string
{
    return "https://{$slug}.".config('hosts.guest_domain');
}

beforeEach(function (): void {
    // La clé du limiteur est hachée : le plus sûr est de repartir d'un cache vide.
    Cache::flush();
});

function throttleFrom(string $ip, array $headers = []): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->get(throttleHost('no-such-wedding').'/', $headers);
}

it('throttles the guest group per IP, unknown sites included', function (): void {
    config()->set('hosts.guest_rate_limit', 3);

    for ($i = 0; $i < 3; $i++) {
        $this->get(throttleHost('no-such-wedding').'/')->assertNotFound();
    }

    $this->get(throttleHost('no-such-wedding').'/')->assertStatus(429);

    // Même IP, autre site : le compteur est par adresse, pas par site.
    Wedding::factory()->published()->create(['slug' => 'lea-marc']);
    $this->get(throttleHost('lea-marc').'/')->assertStatus(429);
});

it('lets the limit be tuned by configuration', function (): void {
    config()->set('hosts.guest_rate_limit', 5);

    for ($i = 0; $i < 5; $i++) {
        $this->get(throttleHost('no-such-wedding').'/')->assertNotFound();
    }

    $this->get(throttleHost('no-such-wedding').'/')->assertStatus(429);
});

it('starts no session on a 404 of the guest group', function (): void {
    config()->set('session.driver', 'database');
    Wedding::factory()->create(['slug' => 'draft-one']);
    $cookie = HostGroup::Guest->sessionCookieName();

    $this->get(throttleHost('no-such-wedding').'/')->assertNotFound()->assertCookieMissing($cookie);
    $this->get(throttleHost('draft-one').'/')->assertNotFound()->assertCookieMissing($cookie);

    expect(DB::table('sessions')->count())->toBe(0);
});

it('still starts a session on a published site', function (): void {
    config()->set('session.driver', 'database');
    Wedding::factory()->published()->create(['slug' => 'lea-marc']);

    $this->get(throttleHost('lea-marc').'/')->assertOk();

    expect(DB::table('sessions')->count())->toBe(1);
});

it('shares one counter across an IPv6 /64', function (): void {
    config()->set('hosts.guest_rate_limit', 3);

    foreach (['2001:db8:1:2::1', '2001:db8:1:2::a', '2001:db8:1:2:ffff:ffff:ffff:ffff'] as $ip) {
        throttleFrom($ip)->assertNotFound();
    }

    throttleFrom('2001:db8:1:2:1234::9')->assertStatus(429);
});

it('keeps separate counters for different IPv6 /64 prefixes', function (): void {
    config()->set('hosts.guest_rate_limit', 1);

    throttleFrom('2001:db8:1:2::1')->assertNotFound();
    throttleFrom('2001:db8:1:3::1')->assertNotFound();
    throttleFrom('2001:db8:1:2::2')->assertStatus(429);
});

it('keeps IPv4 addresses separate and treats mapped IPv6 as IPv4', function (): void {
    config()->set('hosts.guest_rate_limit', 1);

    throttleFrom('203.0.113.7')->assertNotFound();
    throttleFrom('203.0.113.8')->assertNotFound();
    throttleFrom('::ffff:203.0.113.7')->assertStatus(429);
});

it('is not bypassed by a changing X-Forwarded-For', function (): void {
    config()->set('hosts.guest_rate_limit', 2);

    throttleFrom('203.0.113.7', ['X-Forwarded-For' => '198.51.100.1'])->assertNotFound();
    throttleFrom('203.0.113.7', ['X-Forwarded-For' => '198.51.100.2'])->assertNotFound();
    throttleFrom('203.0.113.7', ['X-Forwarded-For' => '198.51.100.3'])->assertStatus(429);
});

it('never lets a zero or negative limit cut every site off', function (): void {
    config()->set('hosts.guest_rate_limit', 0);

    throttleFrom('203.0.113.7')->assertNotFound();
    throttleFrom('203.0.113.7')->assertStatus(429);
    Cache::flush();

    config()->set('hosts.guest_rate_limit', -5);
    throttleFrom('203.0.113.7')->assertNotFound();
});
