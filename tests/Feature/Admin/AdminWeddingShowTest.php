<?php

declare(strict_types=1);

pest()->group('front');

use App\Domains\Access\Internal\AccountInvitation;
use App\Domains\Access\Public\Actions\AcceptAccessLink;
use App\Domains\Access\Public\Actions\IssueAccessLink;
use App\Domains\Access\Public\Actions\IssueAccessLinkAsPlatformAdmin;
use App\Domains\Access\Public\Exceptions\AccessLinkRefused;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Access\Public\Queries\CanAccessWedding;
use App\Domains\Access\Public\Queries\ShowWeddingAsPlatformAdmin;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Internal\PlatformAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\Admin\ConsoleTotp;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 22c3 (S1, S5, S11, m310, m316, m317) : fiche d'un mariage dans la console et lien d'accès des mariés, affiché une seule fois.
 */

function showUrl(string $slug, string $suffix = ''): string
{
    return 'https://'.config('hosts.admin').'/weddings/'.$slug.$suffix;
}

function showAdmin(): User
{
    $user = User::factory()->create();
    $user->forceFill(['is_platform_admin' => true])->save();
    ConsoleTotp::enrol($user);

    return $user;
}

function showSignedIn(mixed $test): User
{
    $admin = showAdmin();
    $test->actingAs($admin, 'admin')->withSession(ConsoleTotp::verifiedSession($admin));

    return $admin;
}

function showWedding(string $slug = 'lea-et-marc'): Wedding
{
    $wedding = new Wedding(['slug' => $slug, 'partner_one' => 'Léa', 'partner_two' => 'Marc', 'wedding_date' => '2027-06-13', 'venue' => 'Château secret']);
    $wedding->save();

    return $wedding;
}

describe('page', function (): void {
    it('shows the names, the date and the site address, and audits the read with ip and user agent', function (): void {
        $wedding = showWedding();
        $admin = showSignedIn($this);

        $this->withHeader('User-Agent', 'console-test/1.0')->get(showUrl('lea-et-marc'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('wedding', false)
                ->where('wedding.slug', 'lea-et-marc')
                ->where('wedding.partnerOne', 'Léa')
                ->where('wedding.partnerTwo', 'Marc')
                ->where('wedding.date', '2027-06-13')
                ->where('wedding.siteUrl', fn ($url) => str_contains($url, '://lea-et-marc.'))
                ->etc());

        $event = PlatformAuditEvent::query()->where('action', PlatformAuditAction::WeddingViewed)->sole();

        expect($event->user_id)->toBe($admin->id)
            ->and($event->context)->toBe(['wedding' => $wedding->id])
            ->and($event->user_agent)->toBe('console-test/1.0')
            ->and($event->ip)->not->toBeNull();
    });

    it('exposes only allow-listed fields: no venue, no id', function (): void {
        showWedding();
        showSignedIn($this);

        $props = $this->get(showUrl('lea-et-marc'))->assertOk()->viewData('page')['props']['wedding'];

        expect(array_keys($props))->toBe(['slug', 'partnerOne', 'partnerTwo', 'date', 'siteUrl'])
            ->and(json_encode($props))->not->toContain('Château secret');
    });

    it('encrypts the history of the page (m310)', function (): void {
        showWedding();
        showSignedIn($this);

        expect($this->get(showUrl('lea-et-marc'))->assertOk()->viewData('page')['encryptHistory'] ?? null)->toBeTrue();
    });

    it('answers 404 for an unknown wedding, without a journal entry', function (): void {
        showSignedIn($this);

        $this->get(showUrl('inconnu'))->assertNotFound();
        expect(PlatformAuditEvent::query()->where('action', PlatformAuditAction::WeddingViewed)->count())->toBe(0);
    });

    it('sends a visitor and a plain account to the login, and does not serve the page on the back-office host', function (): void {
        showWedding();

        $this->get(showUrl('lea-et-marc'))->assertRedirect('https://'.config('hosts.admin').'/login');
        $this->post(showUrl('lea-et-marc', '/access-link'))->assertRedirect();
        expect($this->get('https://'.config('hosts.app').'/weddings/lea-et-marc')->getStatusCode())->not->toBe(200)
            ->and(PlatformAuditEvent::query()->where('action', PlatformAuditAction::WeddingViewed)->count())->toBe(0);
    });

    it('refuses the Query to an account that is not a platform admin, without a journal entry', function (): void {
        showWedding();

        expect(fn () => app(ShowWeddingAsPlatformAdmin::class)(User::factory()->create(), 'lea-et-marc', Request::create('/')))
            ->toThrow(AuthorizationException::class);
        expect(PlatformAuditEvent::query()->count())->toBe(0);
    });

    it('links each wedding of the list to its page', function (): void {
        showWedding();
        showSignedIn($this);

        $this->get('https://'.config('hosts.admin').'/weddings')->assertOk()
            ->assertInertia(fn ($page) => $page->where('weddings.0.slug', 'lea-et-marc'));
    });
});

describe('access link', function (): void {
    it('issues the couple link, shows it once, and never in the props', function (): void {
        $wedding = showWedding();
        $admin = showSignedIn($this);

        $response = $this->withHeader('User-Agent', 'console-test/1.0')->postJson(showUrl('lea-et-marc', '/access-link'))->assertOk();
        $url = $response->json('url');

        expect($response->headers->get('Cache-Control'))->toContain('no-store')
            ->and($url)->toContain('://'.config('hosts.app'))->toContain('/invitation/')
            ->and($response->json('expiresAt'))->toBeString();
        $token = basename($url);
        expect(strlen($token))->toBe(22);

        // Jamais en session (ni en mémoire, ni dans la table `sessions` : message éclair, redirection), ni dans la page.
        expect(json_encode(session()->all()))->not->toContain($token)
            ->and(json_encode(DB::table('sessions')->get()))->not->toContain($token);

        $page = $this->get(showUrl('lea-et-marc'))->assertOk();
        expect(json_encode($page->viewData('page')))->not->toContain($token);

        $platform = PlatformAuditEvent::query()->where('action', PlatformAuditAction::AccessLinkIssued)->sole();
        expect($platform->user_id)->toBe($admin->id)
            ->and($platform->ip)->not->toBeNull()
            ->and($platform->user_agent)->toBe('console-test/1.0')
            ->and($platform->context)->toBe(['wedding' => $wedding->id])
            ->and(json_encode(PlatformAuditEvent::query()->get()->map->getAttributes()))->not->toContain($token);
    });

    it('issues a link that opens the 22c2 accept page (m326)', function (): void {
        showWedding();
        showSignedIn($this);

        $url = $this->postJson(showUrl('lea-et-marc', '/access-link'))->assertOk()->json('url');

        expect(app('router')->getRoutes()->match(Request::create($url))->getName())->toBe('access-link.show');
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('auth/access-link'));
    });

    it('lets the couple join with the issued link, with the couple preset', function (): void {
        showWedding();
        showSignedIn($this);

        $token = basename($this->postJson(showUrl('lea-et-marc', '/access-link'))->json('url'));
        $newcomer = User::factory()->create();

        app(AcceptAccessLink::class)($newcomer, $token);

        expect(app(CanAccessWedding::class)($newcomer, Wedding::query()->where('slug', 'lea-et-marc')->sole()))->toBeTrue();
    });

    it('invalidates the previous pending link when a new one is issued, and audits the revocation (m317)', function (): void {
        $wedding = showWedding();
        showSignedIn($this);

        $first = basename($this->postJson(showUrl('lea-et-marc', '/access-link'))->json('url'));
        $second = basename($this->postJson(showUrl('lea-et-marc', '/access-link'))->json('url'));
        $user = User::factory()->create();

        expect($first)->not->toBe($second)
            ->and(fn () => app(AcceptAccessLink::class)($user, $first))->toThrow(AccessLinkRefused::class);

        app(AcceptAccessLink::class)($user, $second);

        app(WeddingContext::class)->run($wedding, function (): void {
            $revoked = AuditEvent::query()->where('action', AuditAction::AccessLinkRevoked)->sole();

            expect($revoked->by_platform_admin)->toBeTrue()
                ->and($revoked->meta)->toBe(['preset' => 'couple'])
                ->and(AuditEvent::query()->where('action', AuditAction::AccessLinkIssued)->count())->toBe(2);
        });
    });

    it('does not touch the pending links of another preset or of another wedding (A/B)', function (): void {
        $ab = TenantAB::fresh();
        $admin = showAdmin();
        $ab->inA(fn () => app(IssueAccessLink::class)(User::factory()->create(), MembershipPreset::CoOrganizer, new DateInterval('P1D')));
        app(IssueAccessLinkAsPlatformAdmin::class)($admin, $ab->b, MembershipPreset::Couple, new DateInterval('P1D'), Request::create('/'));

        app(IssueAccessLinkAsPlatformAdmin::class)($admin, $ab->a, MembershipPreset::Couple, new DateInterval('P1D'), Request::create('/'));
        app(IssueAccessLinkAsPlatformAdmin::class)($admin, $ab->a, MembershipPreset::Couple, new DateInterval('P1D'), Request::create('/'));

        expect($ab->inA(fn () => AccountInvitation::query()->where('preset', MembershipPreset::CoOrganizer)->sole()->consumed_at))->toBeNull()
            ->and($ab->inA(fn () => AccountInvitation::query()->where('preset', MembershipPreset::Couple)->whereNull('consumed_at')->count()))->toBe(1)
            ->and($ab->inB(fn () => AccountInvitation::query()->whereNull('consumed_at')->count()))->toBe(1);
    });

    it('requires the request, which carries the IP and the user agent of the platform event (m316)', function (): void {
        $parameter = (new ReflectionMethod(IssueAccessLinkAsPlatformAdmin::class, '__invoke'))->getParameters()[4];

        expect($parameter->getName())->toBe('request')
            ->and($parameter->allowsNull())->toBeFalse()
            ->and($parameter->isOptional())->toBeFalse();
    });

    it('answers 404 for an unknown wedding, writing nothing', function (): void {
        showWedding();
        showSignedIn($this);

        $this->postJson(showUrl('inconnu', '/access-link'))->assertNotFound();
        expect(PlatformAuditEvent::query()->where('action', PlatformAuditAction::AccessLinkIssued)->count())->toBe(0);
    });

    it('refuses an account that is not a platform admin, even signed in on the admin guard, and issues nothing', function (): void {
        $wedding = showWedding();
        $plain = User::factory()->create();
        $this->actingAs($plain, 'admin')->withSession(ConsoleTotp::verifiedSession($plain));

        $this->postJson(showUrl('lea-et-marc', '/access-link'))->assertRedirect();
        expect(PlatformAuditEvent::query()->where('action', PlatformAuditAction::AccessLinkIssued)->count())->toBe(0)
            ->and(app(WeddingContext::class)->run($wedding, fn () => AccountInvitation::query()->count() + AuditEvent::query()->count()))->toBe(0);
    });
});
