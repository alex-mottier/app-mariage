<?php

declare(strict_types=1);

use App\Domains\Access\Internal\AccountInvitation;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\IssueAccessLink;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Internal\PlatformAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 22c2 : page d'acceptation d'un lien d'accès (S1, S11). Le GET n'use rien, seul le POST d'un compte connecté
 * consomme le lien ; un seul refus pour inconnu, expiré ou déjà utilisé ; limite de débit sur GET et POST (m319).
 */

function accessUrl(string $token = '', string $suffix = ''): string
{
    return 'https://'.config('hosts.app').'/invitation/'.$token.$suffix;
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();
    $this->issuer = Membership::factory()->create()->user;
    $this->ab->actAsA();
    $this->newcomer = User::factory()->create();
    $this->token = app(IssueAccessLink::class)($this->issuer, MembershipPreset::CoOrganizer, new DateInterval('P1D'))->token;
});

it('shows the accept page on GET without consuming anything, even when repeated or by a crawler (S1)', function (): void {
    foreach (['Mozilla/5.0', 'WhatsApp/2.23', 'facebookexternalhit/1.1', 'Slackbot-LinkExpanding 1.0'] as $agent) {
        $this->withHeader('User-Agent', $agent)->get(accessUrl($this->token))->assertOk();
        $this->withHeader('User-Agent', $agent)->head(accessUrl($this->token));
    }

    expect(AccountInvitation::query()->whereNotNull('consumed_at')->count())->toBe(0)
        ->and(Membership::query()->where('user_id', $this->newcomer->id)->count())->toBe(0)
        ->and(AuditEvent::query()->where('action', AuditAction::AccessLinkAccepted)->count())->toBe(0);
});

it('sends noindex and no-referrer headers and a generic page without the token in the props', function (): void {
    $response = $this->get(accessUrl($this->token));

    $response->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(json_encode($response->viewData('page')['props']))->not->toContain($this->token);
});

it('serves the same page for a known and an unknown token on GET (no oracle)', function (): void {
    $known = $this->get(accessUrl($this->token));
    $unknown = $this->get(accessUrl('AAAAAAAAAAAAAAAAAAAAAA'));

    expect($known->viewData('page')['component'])->toBe($unknown->viewData('page')['component'])
        ->and($known->viewData('page')['props'])->toEqual($unknown->viewData('page')['props']);
});

it('accepts on POST for a signed-in account, joins the wedding and lands in its back-office', function (): void {
    $response = $this->actingAs($this->newcomer)->post(accessUrl($this->token));

    $response->assertRedirect('https://'.config('hosts.app').'/w/alpha')
        ->assertHeader('Referrer-Policy', 'no-referrer');
    $this->ab->actAsA();
    expect(Membership::query()->where('user_id', $this->newcomer->id)->exists())->toBeTrue()
        ->and(AccountInvitation::query()->whereNotNull('consumed_at')->count())->toBe(1)
        ->and(AuditEvent::query()->where('action', AuditAction::AccessLinkAccepted)->count())->toBe(1);
});

it('keeps the token across the login encrypted in the session, with an intended URL that has no token (A2)', function (): void {
    $response = $this->post(accessUrl($this->token));

    $response->assertRedirect(route('login'));
    expect(session('url.intended'))->toBe(accessUrl('reprendre'))
        ->and(session('access_link.pending'))->toBeString()->not->toContain($this->token)
        ->and(Crypt::decryptString(session('access_link.pending')))->toContain($this->token)
        ->and(AccountInvitation::query()->whereNotNull('consumed_at')->count())->toBe(0);
});

it('never writes the token in clear in the sessions table, after the GET (A2)', function (): void {
    config(['session.driver' => 'database']);

    $this->get(accessUrl($this->token))->assertOk();

    expect(DB::table('sessions')->count())->toBe(1)
        ->and(DB::table('sessions')->get()->map(fn (object $row): string => json_encode($row).base64_decode((string) $row->payload))->implode(''))->not->toContain($this->token);
});

it('never writes the token in clear in the sessions table, after the POST (A2)', function (): void {
    config(['session.driver' => 'database']);

    $this->post(accessUrl($this->token))->assertRedirect(route('login'));

    $dump = DB::table('sessions')->get()->map(fn (object $row): string => json_encode($row).base64_decode((string) $row->payload))->implode('');
    expect($dump)->toContain('"access_link":{"pending"')->toContain('"intended":"https:')->not->toContain($this->token);
});

it('resumes after the login: one pull, back to the page where Accept must be clicked again', function (): void {
    $this->post(accessUrl($this->token));

    $this->actingAs($this->newcomer)->get(accessUrl('reprendre'))->assertRedirect(accessUrl($this->token));
    expect(session()->has('access_link.pending'))->toBeFalse()
        ->and(AccountInvitation::query()->whereNotNull('consumed_at')->count())->toBe(0);

    $this->actingAs($this->newcomer)->get(accessUrl('reprendre'))->assertRedirect(accessUrl('indisponible'));
});

it('refuses to resume after 15 minutes', function (): void {
    $this->post(accessUrl($this->token));

    $this->travel(15)->minutes();
    $this->travel(1)->seconds();

    $this->actingAs($this->newcomer)->get(accessUrl('reprendre'))->assertRedirect(accessUrl('indisponible'));
    expect(session()->has('access_link.pending'))->toBeFalse();
});

it('refuses to resume when nothing is pending or the value is garbage', function (): void {
    $this->actingAs($this->newcomer)->get(accessUrl('reprendre'))->assertRedirect(accessUrl('indisponible'));

    $this->withSession(['access_link.pending' => 'garbage'])->actingAs($this->newcomer)->get(accessUrl('reprendre'))->assertRedirect(accessUrl('indisponible'));
});

it('forgets the pending token on logout', function (): void {
    $this->actingAs($this->newcomer)->withSession(['access_link.pending' => Crypt::encryptString(json_encode(['token' => $this->token, 'at' => now()->getTimestamp()]))]);

    $this->post(route('logout'));

    expect(session()->has('access_link.pending'))->toBeFalse();
});

it('does not keep the link in the previous URL of the session (m327)', function (): void {
    $this->actingAs($this->newcomer)->get(accessUrl($this->token))->assertOk();

    expect((string) session('_previous.url'))->not->toContain($this->token);
});

it('sends an account with an unverified address to the verification notice, without consuming', function (): void {
    $unverified = User::factory()->unverified()->create();

    $this->actingAs($unverified)->post(accessUrl($this->token))->assertRedirect(route('verification.notice'));

    expect(AccountInvitation::query()->whereNotNull('consumed_at')->count())->toBe(0);
});

it('gives the same refusal for an unknown, expired, used or foreign-wedding link (no oracle)', function (): void {
    $this->ab->actAsA();
    $expired = app(IssueAccessLink::class)($this->issuer, MembershipPreset::CoOrganizer, new DateInterval('PT1H'))->token;
    $used = app(IssueAccessLink::class)($this->issuer, MembershipPreset::CoOrganizer, new DateInterval('P1D'))->token;
    $other = User::factory()->create();
    $this->actingAs($other)->post(accessUrl($used))->assertRedirect();
    $this->travel(2)->hours();

    $where = [];
    foreach (['unknown' => 'AAAAAAAAAAAAAAAAAAAAAA', 'malformed' => 'x', 'expired' => $expired, 'used' => $used] as $label => $token) {
        $response = $this->actingAs($this->newcomer)->post(accessUrl($token));
        $where[$label] = $response->headers->get('Location');
    }

    expect(array_unique($where))->toHaveCount(1)
        ->and(array_values($where)[0])->toBe(accessUrl('indisponible'));
    expect(Membership::query()->where('user_id', $this->newcomer->id)->count())->toBe(0);
});

it('renders one French error page that does not say which of the three it is', function (): void {
    $response = $this->actingAs($this->newcomer)->get(accessUrl('indisponible'));

    $response->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    expect($response->viewData('page')['component'])->toBe('auth/access-link-unusable');
});

it('does not consume the link of an account that is already a member of the wedding', function (): void {
    $member = Membership::factory()->create()->user;
    $this->ab->actAsA();

    $this->actingAs($member)->post(accessUrl($this->token))->assertRedirect(route('dashboard'));

    expect(AccountInvitation::query()->whereNotNull('consumed_at')->count())->toBe(0);
});

it('opens only the wedding that owns the link: a link of A never grants anything in B, and the page never shows B', function (): void {
    $this->actingAs($this->newcomer)->post(accessUrl($this->token))->assertRedirect('https://'.config('hosts.app').'/w/alpha');

    expect($this->ab->inA(fn () => Membership::query()->where('user_id', $this->newcomer->id)->exists()))->toBeTrue()
        ->and($this->ab->inB(fn () => Membership::query()->where('user_id', $this->newcomer->id)->exists()))->toBeFalse();
    $this->ab->assertBIntact();
    $this->ab->assertNoLeak($this->get(accessUrl($this->token)));
});

describe('rate limits (m319)', function (): void {
    beforeEach(function (): void {
        config(['hosts.access_link_page_rate_limit' => 3, 'hosts.access_link_accept_user_rate_limit' => 2, 'hosts.access_link_accept_ip_rate_limit' => 4]);
    });

    it('limits the GET page per IP and records one platform event without the token', function (): void {
        foreach (range(1, 3) as $i) {
            $this->get(accessUrl($this->token))->assertOk();
        }
        $this->get(accessUrl($this->token))->assertStatus(429);
        $this->get(accessUrl($this->token))->assertStatus(429);

        $event = PlatformAuditEvent::query()->where('action', PlatformAuditAction::AccessLinkThrottled)->sole();
        expect($event->context)->toBe(['limiter' => 'access-link.page'])
            ->and(json_encode($event->toArray()))->not->toContain($this->token);
    });

    it('limits the POST per account, whatever the IP', function (): void {
        foreach (['AAAAAAAAAAAAAAAAAAAAAA', 'BBBBBBBBBBBBBBBBBBBBBB'] as $bad) {
            $this->actingAs($this->newcomer)->post(accessUrl($bad))->assertRedirect(accessUrl('indisponible'));
        }
        $this->actingAs($this->newcomer)->post(accessUrl($this->token))->assertStatus(429);

        expect(Membership::query()->where('user_id', $this->newcomer->id)->count())->toBe(0);
        $event = PlatformAuditEvent::query()->where('action', PlatformAuditAction::AccessLinkThrottled)->sole();
        expect($event->context)->toBe(['limiter' => 'access-link.accept'])
            ->and($event->user_id)->toBe($this->newcomer->id)
            ->and(json_encode($event->toArray()))->not->toContain($this->token);
    });

    it('limits the POST per IP across accounts', function (): void {
        foreach (range(1, 4) as $i) {
            $this->actingAs(User::factory()->create())->post(accessUrl('AAAAAAAAAAAAAAAAAAAAAA'))->assertRedirect();
        }

        $blocked = User::factory()->create();
        $this->actingAs($blocked)->post(accessUrl($this->token))->assertStatus(429);
        expect(AccountInvitation::query()->whereNotNull('consumed_at')->count())->toBe(0);
        // m336 : the per-IP limiter names the signed-in account too.
        expect(PlatformAuditEvent::query()->where('action', PlatformAuditAction::AccessLinkThrottled)->sole()->user_id)->toBe($blocked->id);
    });
});
