<?php

declare(strict_types=1);

use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Actions\RevokeInvitationLink;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Inertia\Inertia;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 31c : accueil personnalisé du foyer (S1, S3, S8, m94). Les prénoms ne sortent que pour le foyer de la session.
 */

const GR_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';

function grHost(Wedding $wedding): string
{
    return 'https://'.$wedding->slug.'.'.config('hosts.guest_domain');
}

/**
 * Un foyer de deux adultes (et d'un enfant si demandé), avec son lien actif ; rend le foyer et l'URL d'invitation.
 *
 * @return array{0: Household, 1: string}
 */
function grHouseholdIn(Wedding $wedding, string $first = 'Marie', string $second = 'Paul', ?string $child = null): array
{
    return app(WeddingContext::class)->run($wedding, function () use ($wedding, $first, $second, $child): array {
        $household = Household::factory()->create(['name' => 'Famille Dupont']);
        Person::factory()->create(['household_id' => $household->id, 'first_name' => $first, 'last_name' => 'Dupont']);
        Person::factory()->create(['household_id' => $household->id, 'first_name' => $second, 'last_name' => 'Dupont']);

        if ($child !== null) {
            Person::factory()->child()->create(['household_id' => $household->id, 'first_name' => $child, 'last_name' => 'Dupont']);
        }

        app(IssueInvitationLink::class)(User::factory()->create(), $household->id);
        $token = basename((string) parse_url((string) app(RevealInvitationLink::class)($household->id), PHP_URL_PATH));

        return [$household, grHost($wedding).'/i/'.$token];
    });
}

/**
 * @return array<string, mixed>
 */
function grPage(string $url): array
{
    test()->get($url)->assertOk();

    return test()
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])
        ->get($url)
        ->assertOk()
        ->json();
}

/**
 * @return string les balises Open Graph de la page, une par ligne
 */
function grOgTags(string $html): string
{
    preg_match_all('/<meta property="og:[^>]*>/', $html, $matches);

    return implode("\n", $matches[0]);
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->a = $this->ab->a;
    $this->b = $this->ab->b;
    [$this->household, $this->entry] = grHouseholdIn($this->a);
});

it('greets the household of the session by first names, adults first', function (): void {
    [, $entry] = grHouseholdIn($this->a, 'Marie', 'Paul', 'Léo');
    $this->get($entry, ['User-Agent' => GR_SAFARI])->assertStatus(303);

    $page = grPage(grHost($this->a).'/');

    expect($page['component'])->toBe('home')
        ->and($page['props']['household'])->toBe(['firstNames' => ['Marie', 'Paul', 'Léo']]);
});

it('sends no household to an anonymous visitor', function (): void {
    expect(grPage(grHost($this->a).'/')['props']['household'])->toBeNull();
});

it('exposes first names only, nothing else of the household', function (): void {
    $this->get($this->entry, ['User-Agent' => GR_SAFARI]);

    $html = $this->get(grHost($this->a).'/')->assertOk()->getContent();

    expect($html)->toContain('Marie')
        ->not->toContain('Famille Dupont')
        ->not->toContain('Dupont');
});

it('greets nobody once the link is revoked', function (): void {
    $this->get($this->entry, ['User-Agent' => GR_SAFARI]);
    $session = session()->all();
    app(WeddingContext::class)->run($this->a, fn () => app(RevokeInvitationLink::class)(User::factory()->create(), $this->household->id));

    $this->flushSession()->withSession($session);

    expect(grPage(grHost($this->a).'/')['props']['household'])->toBeNull();
});

it('never shows the names of the household of A on the site of B', function (): void {
    $this->get($this->entry, ['User-Agent' => GR_SAFARI]);
    $session = session()->all();

    $this->flushSession()->withSession($session);

    expect(grPage(grHost($this->b).'/')['props']['household'])->toBeNull();
});

it('sends Cache-Control private, no-store on the home, anonymous and personalised', function (): void {
    $anonymous = $this->get(grHost($this->a).'/')->assertOk();
    $this->get($this->entry, ['User-Agent' => GR_SAFARI]);
    $personal = $this->get(grHost($this->a).'/')->assertOk();

    foreach ([$anonymous, $personal] as $response) {
        expect((string) $response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    }
});

it('keeps the preview tags generic with a household session (m94)', function (): void {
    $anonymous = $this->get(grHost($this->a).'/')->getContent();
    $this->get($this->entry, ['User-Agent' => GR_SAFARI]);
    $personal = $this->get(grHost($this->a).'/')->getContent();

    expect(grOgTags((string) $personal))->not->toBe('')
        ->and(grOgTags((string) $personal))->toBe(grOgTags((string) $anonymous))
        ->and(grOgTags((string) $personal))->not->toContain('Marie')->not->toContain('Paul')->not->toContain('Dupont');
});

describe('not you', function (): void {
    it('is a POST protected by CSRF: with a forged token nothing changes', function (): void {
        // Laravel coupe le contrôle CSRF sous test : on le rétablit pour ce test.
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->get($this->entry, ['User-Agent' => GR_SAFARI]);
        $session = session()->all();

        $this->flushSession()->withSession($session)
            ->post(grHost($this->a).'/non-merci', ['_token' => 'forged'])->assertStatus(419);

        expect(session()->has('guest.household'))->toBeTrue();
        $this->post(grHost($this->a).'/non-merci', ['_token' => session()->token()])->assertStatus(303);
        expect(session()->has('guest.household'))->toBeFalse();
    });

    it('is not available as a GET', function (): void {
        $this->get(grHost($this->a).'/non-merci')->assertStatus(405);
    });

    it('invalidates and regenerates the session, then goes back to the anonymous home', function (): void {
        $this->get($this->entry, ['User-Agent' => GR_SAFARI]);
        $before = session()->getId();
        $oldToken = csrf_token();

        $this->post(grHost($this->a).'/non-merci', ['_token' => $oldToken])
            ->assertStatus(303)
            ->assertRedirect(grHost($this->a));

        expect(session()->getId())->not->toBe($before)
            ->and(session()->has('guest.household'))->toBeFalse()
            ->and(csrf_token())->not->toBe($oldToken);
        $this->assertGuest('guest');
    });

    it('goes home for an anonymous visitor and changes nothing', function (): void {
        $this->get(grHost($this->a).'/')->assertOk();

        $this->post(grHost($this->a).'/non-merci', ['_token' => csrf_token()])->assertStatus(303)->assertRedirect(grHost($this->a));
        $this->assertGuest('guest');
    });
});
