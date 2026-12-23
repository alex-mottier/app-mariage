<?php

declare(strict_types=1);

pest()->group('front');

use App\Domains\Core\Internal\Wedding;
use App\Support\Hosts\HostBoundSsrGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use Inertia\Ssr\HttpGateway;

/*
 * Chaque entrée Vite a son bundle SSR et son serveur (ADR 005) : le back-office (`app.tsx`, `inertia.ssr.url`) et le
 * site invité (`guest.tsx`, `inertia.ssr.guest_url`). Une page n'est JAMAIS envoyée au serveur d'un autre hôte : un
 * nom de page commun (`home`) serait sinon rendu avec le composant du mauvais bundle (S4, S8). La console admin n'a pas de SSR.
 */

const APP_SSR = 'http://app-ssr.test:13714';
const GUEST_SSR = 'http://guest-ssr.test:13715';

beforeEach(function (): void {
    config([
        'inertia.ssr.enabled' => true,
        'inertia.ssr.ensure_bundle_exists' => false,
        'inertia.ssr.url' => APP_SSR,
        'inertia.ssr.guest_url' => GUEST_SSR,
    ]);
    Http::fake(['*' => Http::response(['head' => [], 'body' => '<div>ssr</div>'])]);
    Wedding::factory()->published()->create(['slug' => 'demo']);
});

/** @return list<string> URL des requêtes envoyées aux serveurs SSR */
function ssrUrls(): array
{
    return Http::recorded()->map(fn (array $pair): string => $pair[0]->url())->values()->all();
}

it('sends back-office pages to the back-office SSR server only', function (): void {
    $this->get('https://'.config('hosts.app').'/')->assertOk();

    expect(ssrUrls())->toBe([APP_SSR.'/render']);
});

it('sends guest pages to the guest SSR server only, never to the back-office one', function (): void {
    $this->get('https://demo.'.config('hosts.guest_domain').'/')->assertOk();

    expect(ssrUrls())->toBe([GUEST_SSR.'/render']);
});

it('never sends the admin console to any SSR server', function (): void {
    $this->get('https://'.config('hosts.admin').'/login')->assertOk();

    Http::assertNothingSent();
});

it('renders no guest page when the guest bundle is missing, instead of using another bundle', function (): void {
    config(['inertia.ssr.ensure_bundle_exists' => true, 'inertia.ssr.guest_bundle' => base_path('bootstrap/ssr-guest/absent.js')]);

    $this->get('https://demo.'.config('hosts.guest_domain').'/')->assertOk();

    Http::assertNothingSent();
});

it('still honours inertia.ssr.enabled=false on every host', function (): void {
    config(['inertia.ssr.enabled' => false]);

    $this->get('https://'.config('hosts.app').'/')->assertOk();
    $this->get('https://demo.'.config('hosts.guest_domain').'/')->assertOk();

    Http::assertNothingSent();
});

it('sends the page of the host that asked, with the matching component name', function (): void {
    $this->get('https://demo.'.config('hosts.guest_domain').'/')->assertOk();

    Http::assertSent(fn (Request $request): bool => $request->url() === GUEST_SSR.'/render' && $request['component'] === 'home');
});

it('does not render guest or admin pages through the hot SSR endpoint of the back-office entry', function (): void {
    $hot = tempnam(sys_get_temp_dir(), 'hot');
    file_put_contents($hot, 'http://hot-vite.test:5173');
    Vite::useHotFile($hot);

    try {
        // Preuve que le mode hot est bien actif : le back-office passe par le point d'accès de Vite.
        $this->get('https://'.config('hosts.app').'/')->assertOk();
        $this->get('https://demo.'.config('hosts.guest_domain').'/')->assertOk();
        $this->get('https://'.config('hosts.admin').'/login')->assertOk();

        expect(ssrUrls())->toBe(['http://hot-vite.test:5173/__inertia_ssr']);
    } finally {
        @unlink($hot);
    }
});

it('decides from the guest bundle alone whether a guest page can be rendered', function (): void {
    $bundle = tempnam(sys_get_temp_dir(), 'guest-ssr');
    config([
        'inertia.ssr.ensure_bundle_exists' => true,
        'inertia.ssr.guest_bundle' => $bundle,
        'inertia.ssr.bundle' => base_path('bootstrap/ssr/absent.mjs'),
    ]);

    try {
        $this->get('https://demo.'.config('hosts.guest_domain').'/')->assertOk();
    } finally {
        unlink($bundle);
    }

    expect(ssrUrls())->toBe([GUEST_SSR.'/render']);
});

/*
 * `HostBoundSsrGateway` redéfinit une méthode PROTÉGÉE d'`inertia-laravel` (`bundleExists`) : si le paquet la renomme ou
 * change sa signature, la surcharge ne serait plus jamais appelée, sans aucune erreur, et un site du mariage serait rendu
 * (ou refusé) d'après le bundle du back-office. Ce test casse à la montée de version, avant ce silence.
 */
it('still overrides the protected and public methods of the Inertia HTTP gateway it extends', function (): void {
    $parent = new ReflectionClass(HttpGateway::class);
    $own = new ReflectionClass(HostBoundSsrGateway::class);

    foreach (['bundleExists' => true, 'getProductionUrl' => false, 'dispatch' => false] as $name => $protected) {
        $inherited = $parent->getMethod($name);
        $override = $own->getMethod($name);

        expect($override->getDeclaringClass()->getName())->toBe(HostBoundSsrGateway::class, "{$name} is overridden")
            ->and($inherited->isProtected())->toBe($protected, "{$name} visibility in inertia-laravel")
            ->and((string) $override->getReturnType())->toBe((string) $inherited->getReturnType(), "{$name} return type")
            ->and(array_map(fn (ReflectionParameter $p): string => $p->getType().' '.$p->getName(), $override->getParameters()))
            ->toBe(array_map(fn (ReflectionParameter $p): string => $p->getType().' '.$p->getName(), $inherited->getParameters()), "{$name} parameters");
    }

    // Le parent doit encore appeler la méthode surchargée : sinon la surcharge est morte. Lu dans la source du paquet.
    $source = (string) file_get_contents((string) $parent->getFileName());

    expect($source)->toContain('$this->bundleExists()')->toContain('$this->getProductionUrl(');
});
