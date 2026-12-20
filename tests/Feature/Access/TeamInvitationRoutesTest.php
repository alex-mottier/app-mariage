<?php

declare(strict_types=1);

use App\Domains\Access\Internal\AccountInvitation;
use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ListPendingAccessLinks;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 55c2a (S1, S9, S5) : l'écran Équipe invite un co-organisateur et liste les liens en attente. Le lien sort dans une
 * réponse JSON `no-store`, jamais en session ; la liste est bornée, sans jeton ni empreinte, et isolée par mariage (A/B).
 */

function invitationsUrl(string $slug): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/team/invitations';
}

function teamScreenUrl(string $slug): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/team';
}

/** @param  array<string, mixed>  $overrides */
function accountInvitation(object $test, array $overrides = [], string $world = 'A'): AccountInvitation
{
    $make = function () use ($test, $overrides): AccountInvitation {
        $invitation = new AccountInvitation;
        $invitation->forceFill([
            'token_hash' => hash('sha256', fake()->uuid()),
            'preset' => MembershipPreset::CoOrganizer,
            'expires_at' => Date::now()->addDays(7),
            'created_by' => $test->couple->id,
            ...$overrides,
        ])->save();

        return $invitation;
    };

    return $world === 'A' ? $test->ab->inA($make) : $test->ab->inB($make);
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->couple = User::factory()->create();
    $this->coOrganizer = User::factory()->create();
    $this->userB = User::factory()->create();

    $this->ab->inA(function (): void {
        Membership::factory()->create(['user_id' => $this->couple->id, 'person_id' => Person::factory()->create()->id]);
        Membership::factory()->coOrganizer()->create(['user_id' => $this->coOrganizer->id, 'person_id' => Person::factory()->create()->id]);
    });
    $this->ab->inB(fn () => Membership::factory()->create(['user_id' => $this->userB->id]));
});

describe('invite', function (): void {
    it('returns the link once as no-store JSON and never puts the token in the session', function (): void {
        $response = $this->actingAs($this->couple)->postJson(invitationsUrl('alpha'))->assertOk();

        $url = (string) $response->json('url');
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
        expect($response->json())->toHaveKeys(['url', 'expiresAt']);

        $token = basename((string) parse_url($url, PHP_URL_PATH));

        expect($token)->not->toBe('')
            ->and(json_encode(session()->all(), JSON_THROW_ON_ERROR))->not->toContain($token);

        $this->actingAs($this->couple)->get('https://'.config('hosts.app').'/w/alpha/team')->assertOk()
            ->assertInertia(fn ($page) => $page->has('invitations.links', 1));
        expect(json_encode($this->actingAs($this->couple)->get('https://'.config('hosts.app').'/w/alpha/team')->viewData('page')['props'], JSON_THROW_ON_ERROR))->not->toContain($token);

        $invitation = $this->ab->inA(fn () => AccountInvitation::query()->sole());

        expect($invitation->preset)->toBe(MembershipPreset::CoOrganizer);
    });

    it('invites with budget access when asked', function (): void {
        $this->actingAs($this->couple)->postJson(invitationsUrl('alpha'), ['budget' => true])->assertOk();

        expect($this->ab->inA(fn () => AccountInvitation::query()->sole()->preset))->toBe(MembershipPreset::CoOrganizerWithBudget);
    });

    it('never issues the spouse preset, whatever the request says', function (): void {
        $this->actingAs($this->couple)->postJson(invitationsUrl('alpha'), ['preset' => 'couple', 'budget' => false])->assertOk();

        expect($this->ab->inA(fn () => AccountInvitation::query()->sole()->preset))->toBe(MembershipPreset::CoOrganizer);
    });

    it('refuses an invalid budget flag', function (): void {
        $this->actingAs($this->couple)->postJson(invitationsUrl('alpha'), ['budget' => 'maybe'])->assertUnprocessable();
    });

    it('refuses a member without team.manage, and a member of another wedding', function (): void {
        $this->actingAs($this->coOrganizer)->postJson(invitationsUrl('alpha'))->assertForbidden();
        $this->actingAs($this->userB)->postJson(invitationsUrl('alpha'))->assertNotFound();
        expect($this->ab->inA(fn () => AccountInvitation::query()->count()))->toBe(0);
    });

    it('refuses a budget invitation from a manager who does not hold the budget (S9)', function (): void {
        $this->ab->inA(function (): void {
            $membership = Membership::query()->where('user_id', $this->coOrganizer->id)->sole();
            Grant::factory()->forPerson(Person::query()->findOrFail($membership->person_id))->permission(Permission::TeamManage)->create();
        });

        $this->actingAs($this->coOrganizer)->postJson(invitationsUrl('alpha'), ['budget' => true])->assertForbidden();
        $this->actingAs($this->coOrganizer)->postJson(invitationsUrl('alpha'))->assertOk();
    });

    it('requires a login', function (): void {
        $this->postJson(invitationsUrl('alpha'))->assertUnauthorized();
    });
});

describe('pending list', function (): void {
    it('lists pending and expired links, never accepted or revoked ones, and no token or hash', function (): void {
        $pending = accountInvitation($this);
        accountInvitation($this, ['expires_at' => Date::now()->subDay()]);
        accountInvitation($this, ['consumed_at' => Date::now(), 'consumed_by' => null]);
        accountInvitation($this, ['revoked_at' => Date::now()]);

        $list = $this->ab->inA(fn () => app(ListPendingAccessLinks::class)());

        expect($list->total)->toBe(2)
            ->and(collect($list->links)->pluck('state')->sort()->values()->all())->toBe(['expired', 'pending'])
            ->and(collect($list->links)->pluck('id')->all())->toContain($pending->id);

        foreach ($list->toArray()['links'] as $link) {
            expect(array_keys($link))->toBe(['id', 'preset', 'state', 'createdAt', 'expiresAt']);
        }

        expect(json_encode($list->toArray(), JSON_THROW_ON_ERROR))->not->toContain('token');
    });

    it('is bounded: only the latest links come back, with the total', function (): void {
        foreach (range(1, ListPendingAccessLinks::LIMIT + 3) as $i) {
            accountInvitation($this, ['created_at' => Date::now()->subMinutes($i)]);
        }

        $this->actingAs($this->couple)->get('https://'.config('hosts.app').'/w/alpha/team')->assertOk()
            ->assertInertia(fn ($page) => $page->has('invitations.links', ListPendingAccessLinks::LIMIT)->where('invitations.total', ListPendingAccessLinks::LIMIT + 3));
    });

    it('never shows a link of another wedding (A/B)', function (): void {
        $mine = accountInvitation($this);
        $theirs = accountInvitation($this, [], 'B');

        $json = json_encode($this->ab->inA(fn () => app(ListPendingAccessLinks::class)()->toArray()), JSON_THROW_ON_ERROR);

        expect($json)->toContain($mine->id)->not->toContain($theirs->id);

        $this->actingAs($this->userB)->get('https://'.config('hosts.app').'/w/bravo/team')->assertOk()
            ->assertInertia(fn ($page) => $page->has('invitations.links', 1)->where('invitations.links.0.id', $theirs->id));
    });
});

describe('expiry audit on opening the team screen (m347)', function (): void {
    it('records the expiration of a link when the team screen opens, once, and only for this wedding', function (): void {
        $stale = accountInvitation($this, ['expires_at' => Date::now()->subHour(), 'created_at' => Date::now()->subDays(2)]);
        $theirs = accountInvitation($this, ['expires_at' => Date::now()->subHour(), 'created_at' => Date::now()->subDays(2)], 'B');

        $this->actingAs($this->couple)->get(teamScreenUrl('alpha'))->assertOk();
        $this->actingAs($this->couple)->get(teamScreenUrl('alpha'))->assertOk();

        $this->ab->actAsA();
        $events = AuditEvent::query()->where('action', AuditAction::AccessLinkExpired)->get();
        expect($events)->toHaveCount(1)->and($events->first()->subject_id)->toBe($stale->id);

        $this->ab->inB(function () use ($theirs): void {
            expect(AuditEvent::query()->where('action', AuditAction::AccessLinkExpired)->count())->toBe(0)
                ->and(AccountInvitation::query()->findOrFail($theirs->id)->expiry_recorded_at)->toBeNull();
        });
    });

    it('does not open the audit trail to a member without team.manage', function (): void {
        accountInvitation($this, ['expires_at' => Date::now()->subHour()]);

        $this->actingAs($this->coOrganizer)->get(teamScreenUrl('alpha'))->assertForbidden();

        $this->ab->actAsA();
        expect(AuditEvent::query()->where('action', AuditAction::AccessLinkExpired)->count())->toBe(0);
    });
});
