<?php

declare(strict_types=1);

use App\Domains\Access\Internal\InvitationLink;
use App\Domains\Access\Internal\InvitationLinkIndex;
use App\Domains\Access\Internal\InvitationToken;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Actions\RegenerateInvitationLink;
use App\Domains\Access\Public\Actions\RevokeInvitationLink;
use App\Domains\Access\Public\Queries\ResolveInvitationToken;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Access\Public\Queries\ShowInvitationLink;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Household;
use App\Support\Tenancy\UnscopedWeddingQuery;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 28a : le lien personnel d'un foyer. Jeton 128 bits jamais en clair en base ni au journal (S2), révocation et
 * remplacement (l'ancien cesse de fonctionner), résolution par empreinte en temps constant, isolation A/B (S5).
 */

function tokenOfUrl(string $url): string
{
    return basename(parse_url($url, PHP_URL_PATH) ?: '');
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->ab->seed(fn (string $label) => Household::factory()->create(['name' => $label]));
    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    $this->household = Household::factory()->create(['name' => 'Famille Martin']);
    $this->ab->actAsA();
});

describe('token', function (): void {
    it('issues a link whose token is 128 bits and never stored readable', function (): void {
        app(IssueInvitationLink::class)($this->user, $this->household->id);

        $url = app(RevealInvitationLink::class)($this->household->id);
        $token = tokenOfUrl((string) $url);
        $row = (array) DB::table('invitation_links')->first();

        expect(strlen($token))->toBe(22)
            ->and(strlen((string) base64_decode(strtr($token, '-_', '+/').'==', true)))->toBe(16)
            ->and($row['token_hash'])->toBe(hash('sha256', $token))
            ->and(json_encode($row))->not->toContain($token)
            ->and($row['token_encrypted'])->not->toContain($token);
    });

    it('builds the link on the guest site of the wedding, with the scheme and port of APP_URL', function (): void {
        config(['app.url' => 'https://app.mariage.localhost:8443']);
        app(IssueInvitationLink::class)($this->user, $this->household->id);

        $url = (string) app(RevealInvitationLink::class)($this->household->id);

        expect(parse_url($url, PHP_URL_HOST))->toBe('alpha.'.config('hosts.guest_domain'))
            ->and(parse_url($url, PHP_URL_PATH))->toStartWith('/i/')
            ->and(parse_url($url, PHP_URL_SCHEME))->toBe('https')
            ->and(parse_url($url, PHP_URL_PORT))->toBe(8443);
    });

    it('keeps one active link per household: a second issue changes nothing', function (): void {
        app(IssueInvitationLink::class)($this->user, $this->household->id);
        $first = app(RevealInvitationLink::class)($this->household->id);
        app(IssueInvitationLink::class)($this->user, $this->household->id);

        expect(app(RevealInvitationLink::class)($this->household->id))->toBe($first)
            ->and(InvitationLink::query()->count())->toBe(1);
    });

    it('never serializes the token or its hash', function (): void {
        app(IssueInvitationLink::class)($this->user, $this->household->id);
        $token = tokenOfUrl((string) app(RevealInvitationLink::class)($this->household->id));
        $link = InvitationLink::query()->firstOrFail();

        expect(json_encode($link))->not->toContain($token)->not->toContain('token_');
    });

    it('has no link to reveal before one is issued', function (): void {
        expect(app(RevealInvitationLink::class)($this->household->id))->toBeNull();
    });
});

describe('revoke and regenerate', function (): void {
    it('revokes the link: it stops resolving as active and cannot be revealed', function (): void {
        app(IssueInvitationLink::class)($this->user, $this->household->id);
        $token = tokenOfUrl((string) app(RevealInvitationLink::class)($this->household->id));

        app(RevokeInvitationLink::class)($this->user, $this->household->id);

        $resolved = app(ResolveInvitationToken::class)($token);

        expect($resolved?->isActive())->toBeFalse()
            ->and(app(RevealInvitationLink::class)($this->household->id))->toBeNull()
            ->and(app(ShowInvitationLink::class)($this->household->id)->active)->toBeFalse();
    });

    it('regenerates: the old token stops working and the new one resolves', function (): void {
        app(IssueInvitationLink::class)($this->user, $this->household->id);
        $old = tokenOfUrl((string) app(RevealInvitationLink::class)($this->household->id));

        app(RegenerateInvitationLink::class)($this->user, $this->household->id);
        $new = tokenOfUrl((string) app(RevealInvitationLink::class)($this->household->id));

        expect($new)->not->toBe($old)
            ->and(app(ResolveInvitationToken::class)($old)?->isActive())->toBeFalse()
            ->and(app(ResolveInvitationToken::class)($new)?->isActive())->toBeTrue()
            ->and(InvitationLink::query()->whereNull('revoked_at')->count())->toBe(1)
            ->and(InvitationLink::query()->count())->toBe(2);
    });

    it('regenerates even when no link exists yet, and revoking twice is harmless', function (): void {
        app(RegenerateInvitationLink::class)($this->user, $this->household->id);
        app(RevokeInvitationLink::class)($this->user, $this->household->id);
        app(RevokeInvitationLink::class)($this->user, $this->household->id);

        expect(InvitationLink::query()->count())->toBe(1);
    });

    it('refuses an unknown household', function (): void {
        expect(fn () => app(IssueInvitationLink::class)($this->user, '0198a5a0-0000-7000-8000-000000000000'))->toThrow(ModelNotFoundException::class)
            ->and(fn () => app(RevokeInvitationLink::class)($this->user, '0198a5a0-0000-7000-8000-000000000000'))->toThrow(ModelNotFoundException::class);
    });
});

describe('resolution', function (): void {
    it('resolves a token to its household, wedding and revocation state, from outside any wedding', function (): void {
        app(IssueInvitationLink::class)($this->user, $this->household->id);
        $token = tokenOfUrl((string) app(RevealInvitationLink::class)($this->household->id));
        $weddingId = $this->household->wedding_id;

        app(WeddingContext::class)->clear();
        $resolved = app(ResolveInvitationToken::class)($token);

        expect($resolved?->householdId)->toBe($this->household->id)
            ->and($resolved?->weddingId)->toBe($weddingId)
            ->and($resolved?->revokedAt)->toBeNull()
            ->and($resolved?->isActive())->toBeTrue();
    });

    it('answers null for an unknown token and for anything that is not a token', function (string $token): void {
        expect(app(ResolveInvitationToken::class)($token))->toBeNull();
    })->with(['unknown' => [str_repeat('A', 22)], 'short' => ['abc'], 'empty' => [''], 'long' => [str_repeat('A', 500)], 'junk' => ["x' OR '1'='1"]]);

    it('compares the hash in constant time', function (): void {
        $source = (string) file_get_contents(app_path('Domains/Access/Public/Queries/ResolveInvitationToken.php'));

        expect($source)->toContain('hash_equals');
    });

    it('reads only by hash: the index refuses to list links', function (): void {
        app(IssueInvitationLink::class)($this->user, $this->household->id);

        expect(fn () => InvitationLinkIndex::query()->get())->toThrow(UnscopedWeddingQuery::class)
            ->and(fn () => InvitationLinkIndex::query()->where('household_id', $this->household->id)->get())->toThrow(UnscopedWeddingQuery::class)
            ->and(fn () => InvitationLinkIndex::query()->update(['revoked_at' => now()]))->toThrow(UnscopedWeddingQuery::class);
    });
});

describe('audit (m47)', function (): void {
    it('audits issue, regenerate and revoke with the household as subject, and never the token or its hash', function (): void {
        app(IssueInvitationLink::class)($this->user, $this->household->id);
        $first = tokenOfUrl((string) app(RevealInvitationLink::class)($this->household->id));
        app(RegenerateInvitationLink::class)($this->user, $this->household->id);
        $second = tokenOfUrl((string) app(RevealInvitationLink::class)($this->household->id));
        app(RevokeInvitationLink::class)($this->user, $this->household->id);

        $events = AuditEvent::query()->orderBy('created_at')->get();

        expect($events->map(fn (AuditEvent $event) => $event->action)->all())->toBe([
            AuditAction::InvitationLinkCreated,
            AuditAction::InvitationLinkRegenerated,
            AuditAction::InvitationLinkRevoked,
        ])->and($events->every(fn (AuditEvent $event) => $event->subject_id === $this->household->id))->toBeTrue();

        $dump = json_encode(DB::table('audit_events')->get());

        foreach ([$first, $second, hash('sha256', $first), hash('sha256', $second)] as $secret) {
            expect($dump)->not->toContain($secret);
        }
    });

    it('does not audit a second issue that changed nothing, nor a revoke without an active link', function (): void {
        app(IssueInvitationLink::class)($this->user, $this->household->id);
        app(IssueInvitationLink::class)($this->user, $this->household->id);
        app(RevokeInvitationLink::class)($this->user, $this->household->id);
        app(RevokeInvitationLink::class)($this->user, $this->household->id);

        expect(AuditEvent::query()->count())->toBe(2);
    });
});

describe('isolation A/B (S5)', function (): void {
    beforeEach(function (): void {
        $this->householdB = $this->ab->inB(fn () => Household::query()->firstOrFail());
        $this->ab->inB(fn () => app(IssueInvitationLink::class)($this->user, $this->householdB->id));
        $this->tokenB = $this->ab->inB(fn () => tokenOfUrl((string) app(RevealInvitationLink::class)($this->householdB->id)));
        $this->ab->actAsA();
    });

    it('cannot issue, regenerate or revoke a link of a household of B from A', function (): void {
        $this->ab->assertBlocked(fn () => app(IssueInvitationLink::class)($this->user, $this->householdB->id), ModelNotFoundException::class);
        $this->ab->assertBlocked(fn () => app(RegenerateInvitationLink::class)($this->user, $this->householdB->id), ModelNotFoundException::class);
        $this->ab->assertBlocked(fn () => app(RevokeInvitationLink::class)($this->user, $this->householdB->id), ModelNotFoundException::class);

        expect($this->ab->inB(fn () => InvitationLink::query()->whereNull('revoked_at')->count()))->toBe(1)
            ->and($this->ab->inB(fn () => InvitationLink::query()->count()))->toBe(1);
    });

    it('cannot reveal or show the link of a household of B from A', function (): void {
        expect(app(RevealInvitationLink::class)($this->householdB->id))->toBeNull()
            ->and(app(ShowInvitationLink::class)($this->householdB->id)->active)->toBeFalse();
    });

    it('does not list the links of B from the model of A', function (): void {
        expect(InvitationLink::query()->count())->toBe(0);
    });

    it('resolves a token of B to B, never to A, and a token of A to A', function (): void {
        $resolved = app(ResolveInvitationToken::class)($this->tokenB);

        expect($resolved?->householdId)->toBe($this->householdB->id)
            ->and($resolved?->weddingId)->toBe($this->householdB->wedding_id)
            ->and($resolved?->weddingId)->not->toBe($this->household->wedding_id);
    });
});

it('does not read or serialize the encrypted token in the cross-wedding index', function (): void {
    $this->ab->inA(fn () => app(IssueInvitationLink::class)($this->user, $this->household->id));
    $token = tokenOfUrl($this->ab->inA(fn () => app(RevealInvitationLink::class)($this->household->id)));

    $link = InvitationLinkIndex::query()->where('token_hash', InvitationToken::hash($token))->firstOrFail();

    expect($link->getAttributes())->not->toHaveKey('token_encrypted')
        ->and(json_encode($link->toArray()))->not->toContain($token)
        ->and(array_keys($link->getAttributes()))->toEqualCanonicalizing(['id', 'wedding_id', 'household_id', 'token_hash', 'revoked_at']);
});
