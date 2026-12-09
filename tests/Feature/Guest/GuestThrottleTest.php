<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Hosts\HostGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/*
 * Tâche 28c (m40, S2) : limite de débit par IP sur tout le groupe invité, 404 compris, et aucune session sur un 404.
 */

function throttleHost(string $slug): string
{
    return "https://{$slug}.".config('hosts.guest_domain');
}

beforeEach(function (): void {
    RateLimiter::clear('guest-site|127.0.0.1');
});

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
