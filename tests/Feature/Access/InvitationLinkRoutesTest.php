<?php

declare(strict_types=1);

use App\Domains\Access\Internal\InvitationLink;
use App\Domains\Access\Internal\InvitationToken;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Queries\ResolveInvitationToken;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Household;
use App\Domains\Guests\Public\Actions\DeleteHousehold;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 28a : routes du lien d'invitation (panneau du foyer). `guests.edit` + limite de débit, isolation A/B en HTTP (S5),
 * le lien ne sort que par la réponse `no-store` du POST « copier » (S2, S8), jamais dans les props ni dans un journal.
 */

function linkUrl(string $slug, string $householdId, string $suffix = ''): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/guests/households/'.$householdId.'/invitation-link'.$suffix;
}

function panelProps(string $slug, string $householdId): array
{
    return test()
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/'))])
        ->get('https://'.config('hosts.app').'/w/'.$slug.'/guests?panel=household:'.$householdId)->assertOk()->json('props');
}

beforeEach(function (): void {
    $this->withoutVite();
    config(['app.url' => 'https://app.mariage.localhost:8443']);
    $this->ab = TenantAB::fresh();
    $this->ab->seed(fn (string $label) => Household::factory()->create(['name' => $label]));
    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    $this->household = Household::factory()->create(['name' => 'Famille Martin']);
    $this->ab->actAsA();
});

describe('flow', function (): void {
    it('creates, copies, regenerates and revokes a link from the household panel', function (): void {
        $this->actingAs($this->user);

        expect(panelProps('alpha', $this->household->id)['invitationLink'])->toBe(['active' => false, 'createdAt' => null]);

        $this->post(linkUrl('alpha', $this->household->id))
            ->assertRedirect('https://'.config('hosts.app').'/w/alpha/guests?panel=household%3A'.$this->household->id);

        expect(panelProps('alpha', $this->household->id)['invitationLink']['active'])->toBeTrue();

        $first = $this->postJson(linkUrl('alpha', $this->household->id, '/reveal'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->json('url');

        expect($first)->toStartWith('https://alpha.'.config('hosts.guest_domain').':8443/i/');

        $this->post(linkUrl('alpha', $this->household->id, '/regenerate'))->assertRedirect();
        $second = $this->postJson(linkUrl('alpha', $this->household->id, '/reveal'))->json('url');

        expect($second)->not->toBe($first)
            ->and(app(ResolveInvitationToken::class)(basename($first))?->isActive())->toBeFalse()
            ->and(app(ResolveInvitationToken::class)(basename($second))?->isActive())->toBeTrue();

        $this->delete(linkUrl('alpha', $this->household->id))->assertRedirect();

        expect(panelProps('alpha', $this->household->id)['invitationLink']['active'])->toBeFalse();
        $this->postJson(linkUrl('alpha', $this->household->id, '/reveal'))->assertNotFound();
    });

    it('never puts the token in the page props, the session or the logs', function (): void {
        $logs = [];
        Log::listen(function ($event) use (&$logs): void {
            $logs[] = $event->message.json_encode($event->context);
        });
        $this->actingAs($this->user);
        $this->post(linkUrl('alpha', $this->household->id));
        $token = basename((string) $this->postJson(linkUrl('alpha', $this->household->id, '/reveal'))->json('url'));

        expect(json_encode(panelProps('alpha', $this->household->id)))->not->toContain($token)
            ->and(json_encode(session()->all()))->not->toContain($token)
            ->and(implode('', $logs))->not->toContain($token)
            ->and(json_encode(DB::table('audit_events')->get()))->not->toContain($token);
    });

    it('audits every copy of the link, with the household as subject and never the token or its hash', function (): void {
        $this->actingAs($this->user);
        $this->post(linkUrl('alpha', $this->household->id));

        $url = $this->postJson(linkUrl('alpha', $this->household->id, '/reveal'))->json('url');
        $this->postJson(linkUrl('alpha', $this->household->id, '/reveal'))->assertOk();
        $token = basename((string) $url);

        $events = $this->ab->inA(fn () => AuditEvent::query()->where('action', AuditAction::InvitationLinkRevealed)->get());

        expect($events)->toHaveCount(2)
            ->and($events->every(fn (AuditEvent $event): bool => $event->subject_type === 'household'
                && $event->subject_id === $this->household->id
                && $event->actor_user_id === $this->user->id
                && $event->meta === []))->toBeTrue()
            ->and(json_encode(DB::table('audit_events')->get()))->not->toContain($token)->not->toContain(InvitationToken::hash($token));
    });

    it('does not audit a copy that finds no active link', function (): void {
        $this->actingAs($this->user)->postJson(linkUrl('alpha', $this->household->id, '/reveal'))->assertNotFound();

        expect($this->ab->inA(fn () => AuditEvent::query()->where('action', AuditAction::InvitationLinkRevealed)->count()))->toBe(0);
    });

    it('revokes the link of a household when the household is deleted', function (): void {
        $this->actingAs($this->user);
        $this->post(linkUrl('alpha', $this->household->id));
        $token = basename((string) $this->postJson(linkUrl('alpha', $this->household->id, '/reveal'))->json('url'));

        $this->ab->inA(fn () => app(DeleteHousehold::class)($this->user, $this->household->id));

        expect(app(ResolveInvitationToken::class)($token)?->isActive())->toBeFalse()
            ->and($this->ab->inA(fn () => InvitationLink::query()->whereNull('revoked_at')->count()))->toBe(0)
            ->and($this->ab->inA(fn () => app(RevealInvitationLink::class)($this->household->id)))->toBeNull();
        $this->postJson(linkUrl('alpha', $this->household->id, '/reveal'))->assertNotFound();
    });

    it('answers 404 to a reveal when the household has no active link', function (): void {
        $this->actingAs($this->user)->postJson(linkUrl('alpha', $this->household->id, '/reveal'))->assertNotFound();
    });
});

describe('policy (S9)', function (): void {
    it('carries can:guests.edit and the write throttle on every link route', function (): void {
        $routes = app('router')->getRoutes();

        foreach (['issue', 'regenerate', 'revoke', 'reveal'] as $action) {
            $middleware = $routes->getByName('wedding.invitation-link.'.$action)?->gatherMiddleware() ?? [];

            expect($middleware)->toContain('can:guests.edit')->toContain('throttle:guests-write');
        }
    });

    it('refuses every link route with 403 without guests.edit, and shows no link state to a reader', function (): void {
        Gate::define('guests.edit', fn (): bool => false);
        $this->actingAs($this->user);
        $this->ab->inA(fn () => app(IssueInvitationLink::class)($this->user, $this->household->id));

        $this->post(linkUrl('alpha', $this->household->id))->assertForbidden();
        $this->post(linkUrl('alpha', $this->household->id, '/regenerate'))->assertForbidden();
        $this->delete(linkUrl('alpha', $this->household->id))->assertForbidden();
        $this->postJson(linkUrl('alpha', $this->household->id, '/reveal'))->assertForbidden();

        expect(panelProps('alpha', $this->household->id)['invitationLink'])->toBeNull()
            ->and($this->ab->inA(fn () => InvitationLink::query()->count()))->toBe(1);
    });

    it('is hidden from a visitor and from an account without membership', function (): void {
        $this->post(linkUrl('alpha', $this->household->id))->assertRedirect();
        $this->actingAs(User::factory()->create())->postJson(linkUrl('alpha', $this->household->id, '/reveal'))->assertNotFound();
    });

    it('does not route a malformed household identifier', function (): void {
        $this->actingAs($this->user)->post(linkUrl('alpha', 'not-a-uuid'))->assertNotFound();
    });
});

describe('isolation A/B over HTTP (S5)', function (): void {
    beforeEach(function (): void {
        $this->householdB = $this->ab->inB(fn () => Household::query()->firstOrFail());
        $this->ab->inB(fn () => app(IssueInvitationLink::class)($this->user, $this->householdB->id));
        $this->urlB = $this->ab->inB(fn () => app(RevealInvitationLink::class)($this->householdB->id));
        $this->ab->actAsA();
        $this->actingAs($this->user);
    });

    it('answers 404 to every write on a household of B, and leaves B intact', function (): void {
        $before = $this->ab->inB(fn () => InvitationLink::query()->count());

        $this->post(linkUrl('alpha', $this->householdB->id))->assertNotFound();
        $this->post(linkUrl('alpha', $this->householdB->id, '/regenerate'))->assertNotFound();
        $this->delete(linkUrl('alpha', $this->householdB->id))->assertNotFound();
        $this->postJson(linkUrl('alpha', $this->householdB->id, '/reveal'))->assertNotFound();

        expect($this->ab->inB(fn () => InvitationLink::query()->count()))->toBe($before)
            ->and($this->ab->inB(fn () => InvitationLink::query()->whereNull('revoked_at')->count()))->toBe(1)
            ->and($this->ab->inB(fn () => AuditEvent::query()->count()))->toBe(1);
        $this->ab->assertBIntact();
    });

    it('opens the panel of A without any link of B', function (): void {
        $this->ab->attackOverHttp(fn () => $this->getJson('https://'.config('hosts.app').'/w/alpha/guests'));
        $props = panelProps('alpha', $this->household->id);

        expect(json_encode($props))->not->toContain(basename((string) $this->urlB));
    });

    it('does not let the token of B be revealed through the path of A', function (): void {
        $response = $this->postJson(linkUrl('alpha', $this->household->id, '/reveal'));

        $response->assertNotFound();
        $this->ab->assertNoLeak($response);
    });
});
