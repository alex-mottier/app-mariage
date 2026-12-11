<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 30 : routage du site du mariage par sous-domaine, accueil anonyme, aperçus (S1, S3).
 */

function siteHost(string $slug): string
{
    return "https://{$slug}.".config('hosts.guest_domain');
}

/**
 * @return array<string, mixed>
 */
function siteProps(string $url): array
{
    test()->get($url)->assertOk();

    return test()
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])
        ->get($url)
        ->assertOk()
        ->json();
}

it('serves the anonymous home of a published wedding from its own sub-domain', function (): void {
    Wedding::factory()->published()->create(['slug' => 'lea-marc', 'partner_one' => 'Léa', 'partner_two' => 'Marc']);

    $page = siteProps(siteHost('lea-marc').'/');

    expect($page['component'])->toBe('home')
        ->and($page['props']['wedding'])->toBe(['partnerOne' => 'Léa', 'partnerTwo' => 'Marc']);
});

it('exposes only the first names of the couple to an anonymous visitor', function (): void {
    Wedding::factory()->published()->create([
        'slug' => 'lea-marc', 'partner_one' => 'Léa', 'partner_two' => 'Marc',
        'wedding_date' => '2027-06-13', 'venue' => 'Cully, Lavaux',
    ]);

    $html = $this->get(siteHost('lea-marc').'/')->assertOk()->getContent();

    expect($html)->not->toContain('2027')->not->toContain('Cully');
});

it('reads the wedding from the context, not from the route parameter', function (): void {
    Wedding::factory()->published()->create(['slug' => 'alpha', 'partner_one' => 'Ana', 'partner_two' => 'Ben']);
    Wedding::factory()->published()->create(['slug' => 'bravo', 'partner_one' => 'Zoé', 'partner_two' => 'Yan']);

    $source = file_get_contents(app_path('Http/Controllers/GuestHomeController.php'));

    expect($source)->toContain('WeddingContext')->not->toContain("route('slug')")->not->toContain('$slug');
    expect(siteProps(siteHost('bravo').'/')['props']['wedding']['partnerOne'])->toBe('Zoé');
});

describe('existence oracle (S3)', function (): void {
    it('answers a wedding that is not published exactly like an unknown slug', function (): void {
        Wedding::factory()->create(['slug' => 'secret', 'partner_one' => 'Ana', 'partner_two' => 'Ben']);

        $unknown = $this->get(siteHost('inconnu').'/');
        $unpublished = $this->get(siteHost('secret').'/');

        expect($unpublished->getStatusCode())->toBe(404)
            ->and($unpublished->getStatusCode())->toBe($unknown->getStatusCode())
            ->and($unpublished->getContent())->toBe($unknown->getContent())
            ->and($unpublished->getContent())->not->toContain('secret')->not->toContain('Ana');

        $headers = fn ($response): array => collect($response->headers->allPreserveCase())
            ->except(['Date', 'Set-Cookie', 'Content-Length', 'X-RateLimit-Remaining'])->all();
        expect($headers($unpublished))->toBe($headers($unknown));
    });

    it('does the same work for both: one lookup, no extra query for a wedding that exists', function (): void {
        Wedding::factory()->create(['slug' => 'secret']);

        $count = 0;
        DB::listen(function () use (&$count): void {
            $count++;
        });
        $queries = function (string $slug) use (&$count): int {
            $count = 0;
            $this->get(siteHost($slug).'/')->assertNotFound();

            return $count;
        };

        expect($queries('secret'))->toBe($queries('inconnu'));
    });

    it('does not set a context for an unpublished wedding', function (): void {
        Wedding::factory()->create(['slug' => 'secret']);

        // `terminate()` vide le contexte après la requête : on le sonde pendant celle-ci, au rendu du 404.
        $during = [];
        app(ExceptionHandler::class)->renderable(function (NotFoundHttpException $e) use (&$during): null {
            $during[] = app(WeddingContext::class)->has();

            return null;
        });

        $this->get(siteHost('secret').'/')->assertNotFound();

        expect($during)->toBe([false]);
    });

    it('answers a published wedding that goes back offline like an unknown slug', function (): void {
        $wedding = Wedding::factory()->published()->create(['slug' => 'lea-marc']);
        $this->get(siteHost('lea-marc').'/')->assertOk();

        app(WeddingContext::class)->run($wedding, fn () => $wedding->forceFill(['published_at' => null])->save());

        $this->get(siteHost('lea-marc').'/')->assertNotFound();
    });

    it('does not let the wedding publish itself by mass assignment', function (): void {
        $wedding = new Wedding;
        $wedding->fill(['slug' => 'x', 'published_at' => now()]);

        expect($wedding->published_at)->toBeNull();
    });
});

describe('generic previews (S1)', function (): void {
    it('puts only the first names of the couple in the Open Graph tags of every guest page', function (): void {
        Wedding::factory()->published()->create([
            'slug' => 'lea-marc', 'partner_one' => 'Léa', 'partner_two' => 'Marc',
            'wedding_date' => '2027-06-13', 'venue' => 'Cully, Lavaux',
        ]);

        $urls = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_contains((string) $route->getDomain(), '{slug}') && in_array('GET', $route->methods(), true) && ! str_contains($route->uri(), '{'))
            ->map(fn ($route): string => siteHost('lea-marc').'/'.ltrim($route->uri(), '/'))
            ->filter(fn (string $url): bool => ! str_contains($url, '_test') && ! str_ends_with($url, '/repondre'));

        // `/repondre` (32b) sans foyer redirige vers l'accueil : ses balises avec un foyer sont testées dans RsvpSubmissionTest.
        expect($urls)->not->toBeEmpty();

        foreach ($urls as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            expect($html)->toContain('<meta property="og:title" content="Léa &amp; Marc">')
                ->toContain('<meta property="og:type" content="website">')
                ->toContain('<meta property="og:locale" content="fr">')
                ->not->toContain('og:image')->not->toContain('og:url')
                ->not->toContain('2027')->not->toContain('Cully');
        }
    });

    it('falls back to a generic title when the names are not filled in', function (): void {
        Wedding::factory()->published()->create(['slug' => 'anonyme']);

        $this->get(siteHost('anonyme').'/')->assertOk()
            ->assertSee('<meta property="og:title" content="'.e(__('guest.preview.title')).'">', false);
    });

    it('does not read the render language from the request', function (): void {
        Wedding::factory()->published()->create(['slug' => 'lea-marc']);

        $this->get(siteHost('lea-marc').'/?lang=de&locale=de', ['Accept-Language' => 'de'])
            ->assertOk()
            ->assertSee('<html lang="fr">', false)
            ->assertSee('content="fr"', false);
    });

    it('never consumes anything on a GET: the only state-changing routes are POSTs (preview button 31a, not you 31c, answers 32a, companion 32d)', function (): void {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_contains((string) $route->getDomain(), '{slug}'));

        foreach ($routes as $route) {
            expect($route->methods())->each->toBeIn(in_array($route->getName(), ['guest.invitation.open', 'guest.household.forget', 'guest.rsvp.submit', 'guest.rsvp.companion'], true) ? ['POST'] : ['GET', 'HEAD']);
        }
    });
});

it('forbids any cache of a guest page (S8)', function (): void {
    Wedding::factory()->published()->create(['slug' => 'lea-marc']);

    $cache = $this->get(siteHost('lea-marc').'/')->assertOk()->headers->get('Cache-Control');

    expect($cache)->toContain('no-store')->toContain('private');
});

describe('isolation A/B', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->ab->inA(fn () => $this->ab->a->forceFill(['partner_one' => 'Ana', 'partner_two' => 'Ben'])->save());
    });

    it('shows nothing of B on the sub-domain of A', function (): void {
        $this->ab->attackOverHttp(fn () => $this->get(siteHost('alpha').'/'));

        expect($this->ab->returned->getContent())->toContain('Ana')->not->toContain('bravo')
            ->not->toContain($this->ab->b->partner_one)->not->toContain($this->ab->b->partner_two);
    });

    it('does not let a host header trick serve B on the sub-domain of A', function (): void {
        $this->ab->attackOverHttp(fn () => $this->get(siteHost('alpha').'/', ['X-Forwarded-Host' => 'bravo.'.config('hosts.guest_domain')]));

        expect($this->ab->returned->getContent())->toContain('Ana')->not->toContain('bravo')
            ->not->toContain($this->ab->b->partner_one)->not->toContain($this->ab->b->partner_two);
    });

    it('does not open the page of B on the sub-domain of A through the path', function (): void {
        $this->ab->attackOverHttp(fn () => $this->get(siteHost('alpha').'/bravo'), expectedStatus: 404);
    });
});
