<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * Le bundle SSR est celui du back-office (app.tsx) : les pages invité et admin ne doivent jamais lui être envoyées.
 * Le SSR par entrée viendra avec les tâches 17 et 30.
 */

beforeEach(function (): void {
    config(['inertia.ssr.enabled' => true, 'inertia.ssr.ensure_bundle_exists' => false]);
    Http::fake(['*' => Http::response(['head' => [], 'body' => '<div>ssr</div>'])]);
});

it('sends back-office pages to the SSR server (proves the fake is effective)', function (): void {
    $this->get('https://'.config('hosts.app').'/')->assertOk();

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/render'));
});

it('never sends guest or admin pages to the SSR server', function (): void {
    Wedding::factory()->create(['slug' => 'demo']);

    $this->get('https://demo.'.config('hosts.guest_domain').'/')->assertOk();
    $this->get('https://'.config('hosts.admin').'/')->assertOk();

    Http::assertNothingSent();
});

it('still honours inertia.ssr.enabled=false on the back-office', function (): void {
    config(['inertia.ssr.enabled' => false]);

    $this->get('https://'.config('hosts.app').'/')->assertOk();

    Http::assertNothingSent();
});
