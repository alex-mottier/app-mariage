<?php

declare(strict_types=1);

use App\Domains\Access\Internal\AccountInvitation;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\AcceptAccessLink;
use App\Domains\Access\Public\Actions\IssueAccessLink;
use App\Domains\Access\Public\Actions\IssueAccessLinkAsPlatformAdmin;
use App\Domains\Access\Public\Exceptions\AccessLinkRefused;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Access\Public\Queries\CountPendingAccessLinks;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Internal\PlatformAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 22c1 : lien d'accès à usage unique (S1, S11). Jeton jamais stocké lisible, consommation atomique, préréglage `Couple`
 * réservé à la console, expiration, isolation A/B (S5), audit sans le jeton.
 */

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();
    $this->issuer = Membership::factory()->create()->user;
    $this->ab->actAsA();
    $this->newcomer = User::factory()->create();
    $this->day = new DateInterval('P1D');
});

describe('issue', function (): void {
    it('stores only the hash of the token, never the token', function (): void {
        $issued = app(IssueAccessLink::class)($this->issuer, MembershipPreset::CoOrganizer, $this->day);
        $row = (array) DB::table('account_invitations')->first();

        expect(strlen($issued->token))->toBe(22)
            ->and($row['token_hash'])->toBe(hash('sha256', $issued->token))
            ->and(json_encode($row))->not->toContain($issued->token)
            ->and(Schema::getColumnListing('account_invitations'))->not->toContain('token', 'token_encrypted')
            ->and(AccountInvitation::query()->first()->toArray())->not->toHaveKey('token_hash')
            ->and(print_r($issued, true))->not->toContain($issued->token);
    });

    it('refuses the couple preset on the wedding side', function (): void {
        expect(fn () => app(IssueAccessLink::class)($this->issuer, MembershipPreset::Couple, $this->day))
            ->toThrow(AccessLinkRefused::class);
        expect(AccountInvitation::query()->count())->toBe(0);
    });

    it('bounds the validity', function (): void {
        $issue = app(IssueAccessLink::class);

        expect(fn () => $issue($this->issuer, MembershipPreset::CoOrganizer, new DateInterval('P31D')))->toThrow(InvalidArgumentException::class)
            ->and(fn () => $issue($this->issuer, MembershipPreset::CoOrganizer, new DateInterval('PT0S')))->toThrow(InvalidArgumentException::class);
        expect(AccountInvitation::query()->count())->toBe(0);
    });

    it('audits the issue without the token', function (): void {
        $issued = app(IssueAccessLink::class)($this->issuer, MembershipPreset::CoOrganizerWithBudget, $this->day);
        $event = AuditEvent::query()->where('action', AuditAction::AccessLinkIssued)->sole();

        expect($event->meta)->toBe(['preset' => 'co_organizer_budget'])
            ->and($event->subject_id)->toBe($issued->id)
            ->and($event->by_platform_admin)->toBeFalse()
            ->and(json_encode($event->getAttributes()))->not->toContain($issued->token)->not->toContain(hash('sha256', $issued->token));
    });
});

describe('platform issue', function (): void {
    it('lets the platform admin issue the couple preset, audited on both journals', function (): void {
        $admin = User::factory()->platformAdmin()->create();
        $issued = app(IssueAccessLinkAsPlatformAdmin::class)($admin, $this->ab->a, MembershipPreset::Couple, $this->day, Request::create('/'));

        $this->ab->actAsA();
        $event = AuditEvent::query()->where('action', AuditAction::AccessLinkIssued)->sole();
        $platform = PlatformAuditEvent::query()->where('action', PlatformAuditAction::AccessLinkIssued)->sole();

        expect($event->by_platform_admin)->toBeTrue()
            ->and($event->meta)->toBe(['preset' => 'couple'])
            ->and($platform->context)->toBe(['wedding' => $this->ab->a->id])
            ->and($platform->user_id)->toBe($admin->id)
            ->and(json_encode([$event->getAttributes(), $platform->getAttributes()]))->not->toContain($issued->token)
            ->and(AccountInvitation::query()->sole()->preset)->toBe(MembershipPreset::Couple);
    });

    it('refuses a non-admin account and writes nothing', function (): void {
        expect(fn () => app(IssueAccessLinkAsPlatformAdmin::class)($this->issuer, $this->ab->a, MembershipPreset::Couple, $this->day, Request::create('/')))
            ->toThrow(AuthorizationException::class);

        $this->ab->actAsA();
        expect(AccountInvitation::query()->count())->toBe(0);
    });
});

describe('accept', function (): void {
    it('makes the account join the wedding with the preset of the link, audited without the token', function (): void {
        $issued = app(IssueAccessLink::class)($this->issuer, MembershipPreset::CoOrganizer, $this->day);

        app(AcceptAccessLink::class)($this->newcomer, $issued->token);

        $this->ab->actAsA();
        $invitation = AccountInvitation::query()->sole();
        $event = AuditEvent::query()->where('action', AuditAction::AccessLinkAccepted)->sole();

        expect(Membership::query()->where('user_id', $this->newcomer->id)->sole()->preset)->toBe(MembershipPreset::CoOrganizer)
            ->and($invitation->consumed_by)->toBe($this->newcomer->id)
            ->and($invitation->consumed_at)->not->toBeNull()
            ->and($event->actor_user_id)->toBe($this->newcomer->id)
            ->and($event->meta)->toBe(['preset' => 'co_organizer'])
            ->and(json_encode($event->getAttributes()))->not->toContain($issued->token)
            ->and(app(CountPendingAccessLinks::class)())->toBe(0);
    });

    it('lets only one of two acceptances win and creates one membership', function (): void {
        $issued = app(IssueAccessLink::class)($this->issuer, MembershipPreset::CoOrganizer, $this->day);
        $second = User::factory()->create();

        app(AcceptAccessLink::class)($this->newcomer, $issued->token);
        expect(fn () => app(AcceptAccessLink::class)($second, $issued->token))->toThrow(AccessLinkRefused::class);

        $this->ab->actAsA();
        expect(Membership::query()->where('user_id', $second->id)->exists())->toBeFalse()
            ->and(AccountInvitation::query()->sole()->consumed_by)->toBe($this->newcomer->id);
    });

    it('loses the race when another request consumed the row between the read and the write', function (): void {
        $issued = app(IssueAccessLink::class)($this->issuer, MembershipPreset::CoOrganizer, $this->day);
        $second = User::factory()->create();

        // La ligne est consommée par une autre requête après la lecture de l'index : seul le UPDATE conditionnel tranche.
        AccountInvitation::query()->update(['consumed_at' => Date::now(), 'consumed_by' => $second->id]);

        expect(fn () => app(AcceptAccessLink::class)($this->newcomer, $issued->token))->toThrow(AccessLinkRefused::class);

        $this->ab->actAsA();
        expect(Membership::query()->where('user_id', $this->newcomer->id)->exists())->toBeFalse();
    });

    it('refuses an expired link without writing anything', function (): void {
        $issued = app(IssueAccessLink::class)($this->issuer, MembershipPreset::CoOrganizer, $this->day);
        $this->travel(2)->days();

        expect(fn () => app(AcceptAccessLink::class)($this->newcomer, $issued->token))->toThrow(AccessLinkRefused::class);

        $this->ab->actAsA();
        expect(Membership::query()->where('user_id', $this->newcomer->id)->exists())->toBeFalse()
            ->and(AccountInvitation::query()->sole()->consumed_at)->toBeNull()
            ->and(AuditEvent::query()->where('action', AuditAction::AccessLinkAccepted)->count())->toBe(0);
    });

    it('refuses an unknown or malformed token', function (string $token): void {
        expect(fn () => app(AcceptAccessLink::class)($this->newcomer, $token))->toThrow(AccessLinkRefused::class);
    })->with(['', 'short', str_repeat('A', 22), str_repeat('é', 22), "AAAAAAAAAAAAAAAAAAAAA'--"]);

    it('refuses a link from an account that is already a member, without consuming it or auditing an acceptance', function (): void {
        $issued = app(IssueAccessLink::class)($this->issuer, MembershipPreset::CoOrganizerWithBudget, $this->day);
        $this->ab->actAsA();
        $this->issuer = $this->issuer->fresh();

        expect(fn () => app(AcceptAccessLink::class)($this->issuer, $issued->token))
            ->toThrow(fn (AccessLinkRefused $e) => $e->rule() === 'already_member');

        $this->ab->actAsA();
        expect(Membership::query()->where('user_id', $this->issuer->id)->sole()->preset)->toBe(MembershipPreset::Couple)
            ->and(AccountInvitation::query()->sole()->consumed_at)->toBeNull()
            ->and(AuditEvent::query()->where('action', AuditAction::AccessLinkAccepted)->count())->toBe(0);
    });

    it('keeps a couple link usable by another account after a co-organizer was refused', function (): void {
        $admin = User::factory()->platformAdmin()->create();
        $issued = app(IssueAccessLinkAsPlatformAdmin::class)($admin, $this->ab->a, MembershipPreset::Couple, $this->day, Request::create('/'));
        $this->ab->actAsA();
        $coOrganizer = Membership::factory()->create(['preset' => MembershipPreset::CoOrganizer])->user;

        expect(fn () => app(AcceptAccessLink::class)($coOrganizer, $issued->token))->toThrow(AccessLinkRefused::class);

        app(AcceptAccessLink::class)($this->newcomer, $issued->token);

        $this->ab->actAsA();
        expect(Membership::query()->where('user_id', $this->newcomer->id)->sole()->preset)->toBe(MembershipPreset::Couple)
            ->and(Membership::query()->where('user_id', $coOrganizer->id)->sole()->preset)->toBe(MembershipPreset::CoOrganizer)
            ->and(AuditEvent::query()->where('action', AuditAction::AccessLinkAccepted)->count())->toBe(1);
    });
});

describe('isolation A/B', function (): void {
    it('refuses a link of B presented for A, and a link of A presented for B', function (): void {
        $issuedA = app(IssueAccessLink::class)($this->issuer, MembershipPreset::CoOrganizer, $this->day);
        $issuedB = $this->ab->inB(fn () => app(IssueAccessLink::class)(Membership::factory()->create()->user, MembershipPreset::CoOrganizer, $this->day));
        $this->ab->actAsA();

        expect(fn () => app(AcceptAccessLink::class)($this->newcomer, $issuedB->token, $this->ab->a->id))->toThrow(AccessLinkRefused::class)
            ->and(fn () => app(AcceptAccessLink::class)($this->newcomer, $issuedA->token, $this->ab->b->id))->toThrow(AccessLinkRefused::class);

        expect($this->ab->inA(fn () => Membership::query()->where('user_id', $this->newcomer->id)->exists()))->toBeFalse()
            ->and($this->ab->inB(fn () => Membership::query()->where('user_id', $this->newcomer->id)->exists()))->toBeFalse();
    });

    it('joins only the wedding the link was issued in', function (): void {
        $issuedB = $this->ab->inB(fn () => app(IssueAccessLink::class)(Membership::factory()->create()->user, MembershipPreset::CoOrganizer, $this->day));
        $this->ab->actAsA();

        app(AcceptAccessLink::class)($this->newcomer, $issuedB->token, $this->ab->b->id);

        expect($this->ab->inB(fn () => Membership::query()->where('user_id', $this->newcomer->id)->exists()))->toBeTrue()
            ->and($this->ab->inA(fn () => Membership::query()->where('user_id', $this->newcomer->id)->exists()))->toBeFalse();
    });

    it('hides the links of B from A', function (): void {
        [, $b] = $this->ab->seed(fn () => AccountInvitation::query()->forceCreate([
            'token_hash' => hash('sha256', Str::random(32)),
            'preset' => MembershipPreset::CoOrganizer,
            'expires_at' => now()->addDay(),
            'created_by' => User::factory()->create()->id,
        ]));

        $this->ab->attackFromA(fn () => [AccountInvitation::query()->get(), AccountInvitation::query()->find($b->id), app(CountPendingAccessLinks::class)()]);
    });
});
