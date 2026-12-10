<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Hosts\HostGroup;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

describe('invitation links (31b)', function (): void {
    it('limits /i/* more strictly than the rest of the guest group, per IP', function (): void {
        config()->set('hosts.guest_invitation_rate_limit', 2);
        Wedding::factory()->published()->create(['slug' => 'lea-marc']);
        $link = throttleHost('lea-marc').'/i/'.str_repeat('A', 22);

        $this->get($link)->assertStatus(303);
        $this->get($link)->assertStatus(303);
        $this->get($link)->assertStatus(429);
        $this->post($link)->assertStatus(429);

        // La limite du groupe (120) n'est pas atteinte : le reste du site répond encore.
        $this->get(throttleHost('lea-marc').'/')->assertOk();
    });

    it('keeps a separate counter per IP and lets the limit be tuned', function (): void {
        config()->set('hosts.guest_invitation_rate_limit', 1);
        Wedding::factory()->published()->create(['slug' => 'lea-marc']);
        $link = throttleHost('lea-marc').'/i/'.str_repeat('A', 22);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->get($link)->assertStatus(303);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.8'])->get($link)->assertStatus(303);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->get($link)->assertStatus(429);
    });

    it('starts no session on a throttled link', function (): void {
        config()->set('session.driver', 'database');
        config()->set('hosts.guest_invitation_rate_limit', 1);
        Wedding::factory()->published()->create(['slug' => 'lea-marc']);
        $link = throttleHost('lea-marc').'/i/'.str_repeat('A', 22);

        $this->get($link);
        DB::table('sessions')->delete();

        $this->get($link)->assertStatus(429)->assertCookieMissing(HostGroup::Guest->sessionCookieName());
        expect(DB::table('sessions')->count())->toBe(0);
    });

    it('counts every 429 in the log, without IP, path or token', function (): void {
        config()->set('hosts.guest_invitation_rate_limit', 100);
        config()->set('hosts.guest_rate_limit', 1);
        Wedding::factory()->published()->create(['slug' => 'lea-marc']);
        $token = 'k3J9xQ2mZpL8vR4tYw7NaB'; // gitleaks:allow (faux jeton de test)
        $lines = [];
        Log::listen(function ($event) use (&$lines): void {
            if ($event->message === 'guest.rate_limited') {
                $lines[] = $event;
            }
        });

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->get(throttleHost('lea-marc').'/i/'.$token);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->get(throttleHost('lea-marc').'/i/'.$token)->assertStatus(429);

        expect($lines)->toHaveCount(1)
            ->and($lines[0]->context['limiter'])->toBe('guest-site');
        $serialised = json_encode(array_map(fn ($e) => [$e->message, $e->context], $lines));
        expect($serialised)->not->toContain('203.0.113.7')->not->toContain($token)->not->toContain('lea-marc');
    });

    it('names the invitation limiter when only that one trips', function (): void {
        config()->set('hosts.guest_invitation_rate_limit', 1);
        Wedding::factory()->published()->create(['slug' => 'lea-marc']);
        $limiters = [];
        Log::listen(function ($event) use (&$limiters): void {
            if ($event->message === 'guest.rate_limited') {
                $limiters[] = $event->context['limiter'];
            }
        });
        $link = throttleHost('lea-marc').'/i/'.str_repeat('A', 22);

        $this->get($link);
        $this->get($link)->assertStatus(429);

        expect($limiters)->toBe(['guest-invitation']);
    });
});
