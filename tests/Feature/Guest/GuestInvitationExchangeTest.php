<?php

declare(strict_types=1);

use App\Domains\Access\Internal\InvitationLink;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Actions\RegenerateInvitationLink;
use App\Domains\Access\Public\Actions\RevokeInvitationLink;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Guests\Internal\AccessLog;
use App\Domains\Guests\Public\Data\AccessKind;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Inertia;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 31a : échange du lien d'un foyer contre une session du site du mariage (S1, S2, S3, m80, m81, m89, m92).
 */

const EX_WHATSAPP = 'WhatsApp/2.23.20.0 A';
const EX_VIBER_WEBVIEW = 'Mozilla/5.0 (Linux; Android 13; Pixel 7 Build/TQ3A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/120.0 Mobile Safari/537.36 Viber/21.5.0';
const EX_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';

function exHost(Wedding $wedding): string
{
    return 'https://'.$wedding->slug.'.'.config('hosts.guest_domain');
}

/**
 * Un foyer et son lien actif dans le mariage donné ; rend le foyer et le jeton.
 *
 * @return array{0: Household, 1: string}
 */
function exLinkIn(Wedding $wedding, string $name = 'Famille Martin'): array
{
    return app(WeddingContext::class)->run($wedding, function () use ($name): array {
        $household = Household::factory()->create(['name' => $name]);
        app(IssueInvitationLink::class)(User::factory()->create(), $household->id);

        return [$household, basename((string) parse_url((string) app(RevealInvitationLink::class)($household->id), PHP_URL_PATH))];
    });
}

/**
 * @return list<string>
 */
function exKinds(Wedding $wedding): array
{
    return app(WeddingContext::class)->run($wedding, fn () => AccessLog::query()->pluck('kind')->map(fn ($k) => $k->value)->all());
}

function exInContext(Wedding $wedding, Closure $callback): mixed
{
    return app(WeddingContext::class)->run($wedding, $callback);
}

/**
 * @return array{0: int, 1: string|null, 2: string|null}
 */
function exSnapshot(TestResponse $response): array
{
    return [$response->getStatusCode(), $response->headers->get('Location'), $response->headers->get('Referrer-Policy')];
}

/*
 * Ce que le mode worker fait entre deux requêtes : le test garde la même application, on vide donc à la main
 * l'utilisateur mémorisé du garde et les props partagées d'Inertia (sinon les fermetures de la requête
 * précédente survivraient).
 */
function resetRequestState(): void
{
    test()->flushSession();
    auth('web')->forgetUser();
    Inertia::flushShared();
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->a = $this->ab->a;
    $this->b = $this->ab->b;
    [$this->household, $this->token] = exLinkIn($this->a);
    $this->url = exHost($this->a).'/i/'.$this->token;
});

describe('exchange', function (): void {
    it('answers 303 to the clean home, never loads a page, sends no-referrer and starts the household session', function (): void {
        $response = $this->get($this->url, ['User-Agent' => EX_SAFARI]);

        $response->assertStatus(303)->assertRedirect(exHost($this->a))->assertHeader('Referrer-Policy', 'no-referrer');
        expect($response->getContent())->not->toContain($this->token)
            ->and($response->headers->get('Location'))->not->toContain($this->token);
        expect(session('guest.household'))->toBe($this->household->id);
    });

    it('regenerates the session id at the exchange (fixation)', function (): void {
        $this->get(exHost($this->a).'/')->assertOk();
        $before = session()->getId();

        $this->get($this->url, ['User-Agent' => EX_SAFARI])->assertStatus(303);

        expect(session()->getId())->not->toBe($before);
    });

    it('logs an opened entry for the household, with the wedding of the sub-domain', function (): void {
        $this->get($this->url, ['User-Agent' => EX_SAFARI]);

        expect(exKinds($this->a))->toBe(['opened'])
            ->and(exKinds($this->b))->toBe([]);
    });

    it('keeps the household recognised on the next pages, and forgets it once the link is revoked', function (): void {
        $this->get($this->url, ['User-Agent' => EX_SAFARI]);
        $session = session()->all();

        $this->flushSession()->withSession($session)->get(exHost($this->a).'/')->assertOk();
        $this->assertAuthenticated('guest');

        exInContext($this->a, fn () => app(RevokeInvitationLink::class)(User::factory()->create(), $this->household->id));

        $this->flushSession()->withSession($session)->get(exHost($this->a).'/')->assertOk();
        $this->assertGuest('guest');
        expect(session()->has('guest.household'))->toBeFalse();
    });

    it('drops a session opened with a link that was replaced', function (): void {
        $this->get($this->url, ['User-Agent' => EX_SAFARI]);
        $session = session()->all();

        exInContext($this->a, fn () => app(RegenerateInvitationLink::class)(User::factory()->create(), $this->household->id));

        $this->flushSession()->withSession($session)->get(exHost($this->a).'/');
        $this->assertGuest('guest');
    });

    it('drops the session when the household is deleted', function (): void {
        $this->get($this->url, ['User-Agent' => EX_SAFARI]);
        $session = session()->all();

        exInContext($this->a, fn () => $this->household->delete());

        $this->flushSession()->withSession($session)->get(exHost($this->a).'/');
        $this->assertGuest('guest');
    });

    it('refuses a session whose household belongs to another wedding than the sub-domain', function (): void {
        [$other] = exLinkIn($this->b);
        // L'identifiant réel du lien de B (pas le jeton) : seule la comparaison de mariage doit refuser la session.
        $otherLinkId = exInContext($this->b, fn () => InvitationLink::query()->where('household_id', $other->id)->value('id'));
        expect($otherLinkId)->toBeString();
        $this->withSession(['guest.link' => $otherLinkId, 'guest.household' => $other->id, 'guest.wedding' => $this->b->id])
            ->get(exHost($this->a).'/')->assertOk();

        $this->assertGuest('guest');
    });

    it('does not treat a session cookie of the sub-domain of A as a household of B', function (): void {
        $this->get($this->url, ['User-Agent' => EX_SAFARI]);
        $session = session()->all();

        $this->flushSession()->withSession($session)->get(exHost($this->b).'/')->assertOk();

        $this->assertGuest('guest');
    });

    it('never reads the web guard on the wedding site: a back-office login has no effect', function (): void {
        $user = User::factory()->create();
        $this->actingAs($user)->get(exHost($this->a).'/')->assertOk();

        $this->assertGuest('guest');
        expect($this->get(exHost($this->a).'/')->getContent())->not->toContain($user->email);
    });

    it('ignores a real remember_web cookie replayed on the wedding site, while it logs in on the back-office', function (): void {
        $user = User::factory()->create();
        $login = $this->post('https://'.config('hosts.app').'/login', ['email' => $user->email, 'password' => 'password', 'remember' => true]);
        $name = auth('web')->getRecallerName();
        $value = $login->getCookie($name)?->getValue();
        expect($value)->not->toBeNull();

        // Témoin : le même cookie, seul, reconnecte le compte sur l'hôte du back-office.
        resetRequestState();
        $this->withCookie($name, $value)->get('https://'.config('hosts.app').'/dashboard');
        expect(auth('web')->hasUser())->toBeTrue();

        resetRequestState();
        $response = $this->withCookie($name, $value)->get(exHost($this->a).'/');

        $response->assertOk();
        expect(auth('web')->hasUser())->toBeFalse();
        $this->assertGuest('guest');
        expect($response->getContent())->not->toContain($user->email);
    });
});

describe('session never holds the token (A1, S2)', function (): void {
    /**
     * Rend tout ce que la session contient, y compris ce que le pilote a écrit (ligne de `sessions` en base).
     */
    $dump = function (): string {
        $stored = DB::table('sessions')->pluck('payload')->map(fn ($p) => base64_decode((string) $p, true) ?: '')->implode("\n");

        return json_encode(session()->all()).$stored;
    };

    it('keeps the token out of the session after a successful exchange, a preview and a refused link', function () use ($dump): void {
        config(['session.driver' => 'database']);
        $refused = 'zzzz'.substr($this->token, 4);

        foreach ([
            [$this->url, EX_SAFARI, $this->token],
            [$this->url, EX_WHATSAPP, $this->token],
            [exHost($this->a).'/i/'.$refused, EX_SAFARI, $refused],
        ] as [$url, $agent, $token]) {
            $this->flushSession();
            $this->get($url, ['User-Agent' => $agent]);

            expect(DB::table('sessions')->count())->toBeGreaterThan(0);
            expect($dump())->not->toContain($token)
                ->and(json_encode(session()->all()))->not->toContain('/i/');
        }
    });

    it('keeps the token out of every session key, including the previous URL and intended', function (): void {
        $this->get($this->url, ['User-Agent' => EX_SAFARI]);

        expect(json_encode(session()->all()))->not->toContain($this->token);
        expect((string) session()->previousUrl())->not->toContain('/i/');
    });

    it('still records the previous URL on other pages of the wedding site', function (): void {
        $this->get(exHost($this->a).'/')->assertOk();

        expect(session()->previousUrl())->toBe(exHost($this->a));
    });
});

describe('previews', function (): void {
    it('notes a preview, opens no session and returns the generic page only', function (): void {
        $response = $this->get($this->url, ['User-Agent' => EX_WHATSAPP]);

        $response->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        expect(exKinds($this->a))->toBe(['preview'])
            ->and($response->getContent())->not->toContain('Famille Martin')
            ->and($response->getContent())->toContain('og:title');
        $this->assertGuest('guest');
        expect(session()->has('guest.household'))->toBeFalse();
    });

    it('lets a false preview (Viber webview) open the invitation with the POST button, noted as opened', function (): void {
        $this->get($this->url, ['User-Agent' => EX_VIBER_WEBVIEW])->assertOk();
        $this->assertGuest('guest');

        $this->post($this->url, [], ['User-Agent' => EX_VIBER_WEBVIEW])->assertStatus(303)->assertRedirect(exHost($this->a));

        expect(session('guest.household'))->toBe($this->household->id)
            ->and(exKinds($this->a))->toBe(['preview', 'opened']);
    });
});

describe('one answer for every refused link (m92)', function (): void {
    it('answers identically and writes nothing for unknown, malformed, revoked, other-wedding and deleted-household links', function (): void {
        [$revokedHousehold, $revokedToken] = exLinkIn($this->a, 'Revoked');
        exInContext($this->a, fn () => app(RevokeInvitationLink::class)(User::factory()->create(), $revokedHousehold->id));
        [$deleted, $deletedToken] = exLinkIn($this->a, 'Deleted');
        // Foyer supprimé sans passer par l'Action (lien encore actif) : la relecture du foyer refuse quand même.
        exInContext($this->a, fn () => $deleted->delete());
        [, $otherToken] = exLinkIn($this->b, 'Other');

        $unknown = str_repeat('A', 22);
        $answers = collect([$unknown, 'x', str_repeat('z', 500), $revokedToken, $deletedToken, $otherToken])
            ->map(fn (string $token) => exSnapshot($this->get(exHost($this->a).'/i/'.$token, ['User-Agent' => EX_SAFARI])))
            ->unique(SORT_REGULAR);

        expect($answers)->toHaveCount(1)
            ->and($answers->first()[0])->toBe(303)
            ->and(exKinds($this->a))->toBe([])
            ->and(exKinds($this->b))->toBe([]);
        $this->assertGuest('guest');
    });

    it('answers the POST button identically for a refused link and writes nothing', function (): void {
        [, $otherToken] = exLinkIn($this->b);

        $post = exSnapshot($this->post(exHost($this->a).'/i/'.$otherToken));
        $get = exSnapshot($this->get(exHost($this->a).'/i/'.$otherToken));

        expect($post)->toBe($get)->and(exKinds($this->b))->toBe([])->and(exKinds($this->a))->toBe([]);
        $this->assertGuest('guest');
    });
});

describe('isolation A/B', function (): void {
    it('refuses the link of a household of A presented on the sub-domain of B, without any trace in B', function (): void {
        $this->ab->attackOverHttp(fn () => $this->get(exHost($this->b).'/i/'.$this->token, ['User-Agent' => EX_SAFARI]), 303);

        expect($this->ab->returned->getStatusCode())->toBe(303)
            ->and(exKinds($this->a))->toBe([])
            ->and(exKinds($this->b))->toBe([]);
        $this->assertGuest('guest');
    });

    it('refuses the link of B presented on the sub-domain of A and shows nothing of B', function (): void {
        [, $tokenOfB] = exLinkIn($this->b, 'Famille Bravo');

        $this->ab->attackOverHttp(fn () => $this->get(exHost($this->a).'/i/'.$tokenOfB, ['User-Agent' => EX_SAFARI]), 303);

        expect(exKinds($this->b))->toBe([]);
        $this->assertGuest('guest');
    });
});

it('records no access kind other than opened or preview from the exchange', function (): void {
    $this->get($this->url, ['User-Agent' => EX_SAFARI]);
    $this->get($this->url, ['User-Agent' => EX_WHATSAPP]);

    expect(array_unique(exKinds($this->a)))->each->toBeIn([AccessKind::Opened->value, AccessKind::Preview->value]);
});

describe('HEAD and repeated opens (m93)', function (): void {
    /**
     * @return array{0: int, 1: string|null, 2: string|null, 3: list<string>}
     */
    function exHeadSnapshot(TestResponse $response): array
    {
        return [...exSnapshot($response), collect($response->headers->getCookies())->map->getName()->sort()->values()->all()];
    }

    it('answers HEAD like a refusal: no household session, no log, same status, headers and cookies', function (): void {
        $refused = exHeadSnapshot($this->get(exHost($this->a).'/i/'.str_repeat('A', 22), ['User-Agent' => EX_SAFARI]));
        resetRequestState();

        $head = $this->call('HEAD', $this->url, [], [], [], ['HTTP_USER_AGENT' => EX_SAFARI]);

        expect(exHeadSnapshot($head))->toBe($refused)
            ->and($head->getContent())->toBe('')
            ->and(session()->has('guest.household'))->toBeFalse()
            ->and(exKinds($this->a))->toBe([]);
        $this->assertGuest('guest');
    });

    it('writes one opened entry for a household inside the window, and another once it has passed', function (): void {
        $this->get($this->url, ['User-Agent' => EX_SAFARI]);
        resetRequestState();
        $this->get($this->url, ['User-Agent' => EX_SAFARI])->assertStatus(303);
        resetRequestState();

        expect(exKinds($this->a))->toBe(['opened']);

        $this->travel(config()->integer('guests.access_log_window_minutes') + 1)->minutes();
        $this->get($this->url, ['User-Agent' => EX_SAFARI]);

        expect(exKinds($this->a))->toBe(['opened', 'opened']);
    });

    it('still opens the session on a repeated visit whose log line is skipped', function (): void {
        $this->get($this->url, ['User-Agent' => EX_SAFARI]);
        resetRequestState();

        $this->get($this->url, ['User-Agent' => EX_SAFARI])->assertStatus(303);

        expect(session('guest.household'))->toBe($this->household->id);
    });

    it('counts each household on its own, and previews apart from opens', function (): void {
        [, $otherToken] = exLinkIn($this->a, 'Famille Durand');

        $this->get($this->url, ['User-Agent' => EX_SAFARI]);
        resetRequestState();
        $this->get(exHost($this->a).'/i/'.$otherToken, ['User-Agent' => EX_SAFARI]);
        resetRequestState();
        $this->get($this->url, ['User-Agent' => EX_WHATSAPP]);
        resetRequestState();
        $this->get($this->url, ['User-Agent' => EX_WHATSAPP]);

        expect(exKinds($this->a))->toEqualCanonicalizing(['opened', 'opened', 'preview']);
    });
});
