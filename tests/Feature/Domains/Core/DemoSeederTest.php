<?php

declare(strict_types=1);

use App\Domains\Access\Internal\AccountInvitation;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\InvitationLink;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ListTeamMembers;
use App\Domains\Access\Public\Queries\ListUserWeddings;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Internal\PlatformAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Compliance\Public\Queries\ListAuditEvents;
use App\Domains\Compliance\Public\Queries\ListAuditLog;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Core\Public\Queries\ListEvents;
use App\Domains\Guests\Internal\Attendance;
use App\Domains\Guests\Internal\EventGroupInvitation;
use App\Domains\Guests\Internal\EventPersonException;
use App\Domains\Guests\Internal\RsvpSubmission;
use App\Domains\Guests\Public\Data\GuestListView;
use App\Domains\Guests\Public\Data\GuestResponseStatus;
use App\Domains\Guests\Public\Queries\InvitedEvents;
use App\Domains\Guests\Public\Queries\ListGuests;
use App\Domains\Guests\Public\Queries\ShowHouseholdRsvp;
use App\Domains\Site\Internal\SitePage;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\Tenancy\WeddingRows;

it('seeds the demo weddings, idempotently', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    // `autre` : second site invité, exigé par `make check-cookies` (isolation entre deux sites).
    expect(WeddingRows::slugs())->toBe(['autre', 'demo']);
});

it('gives Camille Rey a plus-one allowance in the demo wedding, once', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $camille = app(WeddingContext::class)->run(Wedding::query()->where('slug', 'demo')->firstOrFail(), fn () => Person::query()->where('first_name', 'Camille')->firstOrFail());

    expect($camille->plus_one_allowed)->toBeTrue()
        ->and($camille->plus_one_of)->toBeNull();
});

it('makes test@example.com a member of both demo weddings, so the wedding selector shows, idempotently', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $user = User::query()->where('email', 'test@example.com')->firstOrFail();
    $stranger = User::factory()->create();

    expect(array_map(fn ($wedding) => $wedding->slug, app(ListUserWeddings::class)($user)))->toBe(['autre', 'demo'])
        ->and(app(ListUserWeddings::class)($stranger))->toBe([]);
});

it('seeds a co-organizer in the demo wedding only, who cannot manage the team, idempotently', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $user = User::query()->where('email', 'coorganisateur@example.com')->firstOrFail();
    $demo = Wedding::query()->where('slug', 'demo')->firstOrFail();
    $permissions = app(WeddingContext::class)->run($demo, fn () => app(ResolvePermissions::class)($user));

    expect(array_map(fn ($wedding) => $wedding->slug, app(ListUserWeddings::class)($user)))->toBe(['demo'])
        ->and($permissions->has(Permission::GuestsEdit))->toBeTrue()
        ->and($permissions->has(Permission::TeamManage))->toBeFalse();
});

it('seeds one removable member in the demo wedding, idempotently (55b1)', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $user = User::query()->where('email', 'membre-retirable@example.com')->firstOrFail();

    expect(array_map(fn ($wedding) => $wedding->slug, app(ListUserWeddings::class)($user)))->toBe(['demo']);
});

it('seeds a team of several members in the demo wedding, a second couple account included, idempotently (55b2c)', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $demo = Wedding::query()->where('slug', 'demo')->firstOrFail();
    $team = app(WeddingContext::class)->run($demo, fn () => app(ListTeamMembers::class)(User::query()->where('email', 'test@example.com')->firstOrFail()));
    $roles = array_map(fn ($member) => $member->role, $team->members);

    expect($team->members)->toHaveCount(6)
        ->and(array_count_values($roles))->toBe(['couple' => 3, 'co_organizer' => 2, 'co_organizer_budget' => 1]);
});

it('gives the demo weddings couple names, a date and a venue, and fills them on an already seeded database', function (): void {
    $this->seed(DatabaseSeeder::class);
    $user = User::query()->where('email', 'test@example.com')->firstOrFail();
    $demo = Wedding::query()->where('slug', 'demo')->firstOrFail();
    app(WeddingContext::class)->run($demo, fn () => $demo->forceFill(['partner_one' => null, 'partner_two' => null, 'wedding_date' => null, 'venue' => null])->save());

    $this->seed(DatabaseSeeder::class);

    $weddings = app(ListUserWeddings::class)($user);

    expect(array_map(fn ($wedding) => [$wedding->slug, $wedding->partnerOne, $wedding->partnerTwo, $wedding->date, $wedding->venue], $weddings))->toBe([
        ['autre', 'Sofia', 'Nathan', '2027-04-24', 'Gruyères'],
        ['demo', 'Léa', 'Marc', '2027-06-13', 'Cully, Lavaux'],
    ]);
});

it('only seeds fictitious data in local and testing', function (string $environment, bool $allowed): void {
    app()->detectEnvironment(fn (): string => $environment);

    if (! $allowed) {
        expect(fn () => (new DatabaseSeeder)->run())->toThrow(RuntimeException::class);
        expect(WeddingRows::count())->toBe(0);

        return;
    }

    $this->seed(DatabaseSeeder::class);

    expect(WeddingRows::count())->toBe(2);
})->with([
    'local' => ['local', true],
    'testing' => ['testing', true],
    'production' => ['production', false],
    'staging' => ['staging', false],
    'empty' => ['', false],
]);

it('seeds a few fictitious guests in each demo wedding, without touching existing ones', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $count = fn (string $slug): int => app(WeddingContext::class)->run(
        Wedding::query()->where('slug', $slug)->firstOrFail(),
        fn (): int => Person::query()->count(),
    );

    expect($count('demo'))->toBe(11)->and($count('autre'))->toBe(4);
});

it('seeds groups, events, invitations, exceptions and invitation links per wedding, idempotently', function (): void {
    $counts = function (): array {
        $rows = [];

        foreach (['demo', 'autre'] as $slug) {
            $rows[$slug] = app(WeddingContext::class)->run(
                Wedding::query()->where('slug', $slug)->firstOrFail(),
                fn (): array => [
                    'groups' => Group::query()->count(),
                    'memberships' => (int) Group::query()->withCount('people')->get()->sum('people_count'),
                    'events' => Event::query()->count(),
                    'invitations' => EventGroupInvitation::query()->count(),
                    'exceptions' => EventPersonException::query()->count(),
                    'links' => InvitationLink::query()->whereNull('revoked_at')->count(),
                ],
            );
        }

        return $rows;
    };

    $this->seed(DatabaseSeeder::class);
    $first = $counts();
    $this->seed(DatabaseSeeder::class);

    expect($counts())->toBe($first)
        ->and($first['demo'])->toBe(['groups' => 4, 'memberships' => 11, 'events' => 4, 'invitations' => 12, 'exceptions' => 2, 'links' => 3])
        ->and($first['autre'])->toBe(['groups' => 2, 'memberships' => 4, 'events' => 2, 'invitations' => 3, 'exceptions' => 1, 'links' => 1]);
});

it('excludes the demo child from the dinner and adds the colleague to it', function (): void {
    $this->seed(DatabaseSeeder::class);

    $demo = Wedding::query()->where('slug', 'demo')->firstOrFail();
    [$dinnerId, $invitedByName] = app(WeddingContext::class)->run($demo, function (): array {
        $dinner = collect(app(ListEvents::class)()->events)->firstWhere('name', 'Dîner');
        $people = Person::query()->get()->keyBy(fn (Person $person): string => $person->first_name);
        $household = Household::query()->where('name', 'Famille Rochat')->firstOrFail();
        $rochat = app(InvitedEvents::class)($household->id)->eventIdsByPerson;

        return [$dinner->id, [
            'Claire' => $rochat[$people['Claire']->id] ?? [],
            'Zoé' => $rochat[$people['Zoé']->id] ?? [],
        ]];
    });

    expect($invitedByName['Claire'])->toContain($dinnerId)->and($invitedByName['Zoé'])->not->toContain($dinnerId);
});

it('seeds an RSVP deadline and the answers of one demo household, idempotently, without health data', function (): void {
    $this->travelTo('2027-01-15 12:00:00');
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $demo = Wedding::query()->where('slug', 'demo')->firstOrFail();

    app(WeddingContext::class)->run($demo, function (): void {
        $household = Household::query()->where('name', 'Famille Rochat')->firstOrFail();
        $form = app(ShowHouseholdRsvp::class)($household->id);

        expect($form?->deadline)->toBe('2027-05-01')
            ->and($form?->open)->toBeTrue()
            ->and(Attendance::query()->count())->toBeGreaterThan(1)
            ->and(RsvpSubmission::query()->count())->toBe(4)
            ->and(RsvpSubmission::query()->where('household_id', $household->id)->count())->toBe(1)
            ->and(Attendance::query()->where('status', 'no')->count())->toBe(2);

        // 35a : le foyer Martin a répondu deux fois (Paul change d'avis pour son dernier événement) ; Hugo n'a rien envoyé.
        $martin = Household::query()->where('name', 'Famille Martin')->firstOrFail();
        expect(RsvpSubmission::query()->where('household_id', $martin->id)->count())->toBe(2);

        // 35b : la famille Nguyen a répondu à moitié (Anh, pas Mai) : « 1/2 », en attente ; Hugo n'a rien envoyé.
        $nguyen = collect(app(ListGuests::class)(GuestListView::Households)->households)->firstWhere('name', 'Famille Nguyen');
        expect([$nguyen?->response, $nguyen?->answered, $nguyen?->total])->toBe([GuestResponseStatus::Pending, 1, 2]);

        $hugo = Person::query()->where('first_name', 'Hugo')->firstOrFail();
        expect(Attendance::query()->where('person_id', $hugo->id)->count())->toBe(0);
    });
});

it('seeds one platform admin without any wedding membership, once (22a)', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $admin = User::query()->where('email', 'admin@example.com')->sole();

    expect($admin->is_platform_admin)->toBeTrue()
        ->and(User::query()->where('is_platform_admin', true)->count())->toBe(1)
        ->and(app(ListUserWeddings::class)($admin))->toBe([]);
});

it('seeds two login lines and the demo wedding creation line in the platform audit, once (23a3, 22b2a)', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(PlatformAuditEvent::query()->count())->toBe(3);
});

it('seeds a few audit log lines in the demo wedding, once (55d)', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $user = User::query()->where('email', 'test@example.com')->firstOrFail();
    $actions = app(WeddingContext::class)->run(
        Wedding::query()->where('slug', 'demo')->firstOrFail(),
        fn (): array => array_map(fn ($event): string => $event->action->value, app(ListAuditEvents::class)($user, ListAuditEvents::MAX)),
    );

    expect(array_count_values($actions)['grant.added'] ?? 0)->toBe(1)
        ->and(array_count_values($actions)['invitation_link.revealed'] ?? 0)->toBeGreaterThanOrEqual(1);
});

it('seeds more than one page of audit log lines in the demo wedding, once (55c3)', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $user = User::query()->where('email', 'test@example.com')->firstOrFail();
    $count = app(WeddingContext::class)->run(
        Wedding::query()->where('slug', 'demo')->firstOrFail(),
        fn (): int => count(app(ListAuditEvents::class)($user, ListAuditEvents::MAX)),
    );

    expect($count)->toBe(ListAuditLog::LIMIT * 2 + 5);
});

it('creates the demo wedding through the console Action, audited, and leaves the visible data unchanged', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $demo = Wedding::query()->where('slug', 'demo')->firstOrFail();

    $audit = app(WeddingContext::class)->run($demo, fn () => AuditEvent::query()->where('action', AuditAction::WeddingCreatedByAdmin)->get());

    expect($audit)->toHaveCount(1)
        ->and($audit->sole()->by_platform_admin)->toBeTrue()
        ->and($demo->partner_one)->toBe('Léa')
        ->and($demo->isPublished())->toBeTrue()
        ->and(app(WeddingContext::class)->run($demo, fn () => Event::query()->count()))->toBe(4);
});

it('seeds one pending access link bound to a guest, once, so its automatic revocation can be tried (55c2b)', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $bound = app(WeddingContext::class)->run(
        Wedding::query()->where('slug', 'demo')->firstOrFail(),
        fn (): int => AccountInvitation::query()->whereNotNull('person_id')->count(),
    );

    expect($bound)->toBe(1);
});

it('seeds a couple member with the two-step code enabled, once (23b)', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $users = User::query()->where('email', '2fa@example.com')->get();

    expect($users)->toHaveCount(1)
        ->and($users->first()->hasEnabledTwoFactorAuthentication())->toBeTrue()
        ->and(decrypt($users->first()->two_factor_recovery_codes))->toContain('demo-recovery-1');
});

it('keeps the starter site as the demo home page and seeds the sanitized trap on another page, idempotently', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $pages = app(WeddingContext::class)->run(Wedding::query()->where('slug', 'demo')->firstOrFail(), fn () => SitePage::query()->pluck('draft', 'slug')->all());

    $home = json_decode($pages['home'], true)['fr']['content'];
    $types = array_map(fn (array $section): string => $section['props']['column1'][0]['type'], $home);

    expect($types)->toBe(['accueil', 'repondre'])
        ->and($pages)->toHaveKey('essai-assainissement')
        ->and($pages['essai-assainissement'])->toContain('Bienvenue')
        ->not->toContain('<script')
        ->not->toContain('javascript:')
        ->not->toContain('onclick');
});
