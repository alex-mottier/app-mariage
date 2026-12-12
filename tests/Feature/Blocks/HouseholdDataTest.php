<?php

declare(strict_types=1);

use App\Auth\GuestViewerResolver;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Domains\Guests\Public\Actions\SetPersonEventException;
use App\Domains\Guests\Public\Actions\SetRsvpDeadline;
use App\Domains\Site\Public\Providers\HouseholdEventsProvider;
use App\Domains\Site\Public\Providers\RsvpDeadlineProvider;
use App\Models\User;
use App\Support\Blocks\BlockValidator;
use App\Support\Blocks\GuestViewer;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingContextMismatch;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\Blocks\DemoSite;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 38b (S8, m102, m181) : les blocs « Programme » et « Répondre » reçoivent les données DU FOYER de la session, et rien
 * d'autre. On compare la charge `data-page` d'un visiteur anonyme, d'un foyer A, d'un autre foyer A et d'un foyer B.
 */

function hdHost(Wedding $wedding): string
{
    return 'https://'.$wedding->slug.'.'.config('hosts.guest_domain');
}

function hdBlock(string $type, string $id, array $props): array
{
    return ['type' => $type, 'props' => ['id' => $id, 'enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []], 'reveal' => 'none', ...$props]];
}

function hdDocument(bool $showVenues = true): stdClass
{
    $blocks = [
        hdBlock('programme', 'programme', ['title' => 'Programme', 'intro' => '', 'showVenues' => $showVenues, 'mapUrl' => '']),
        hdBlock('repondre', 'repondre', ['title' => 'Répondre', 'intro' => '', 'buttonLabel' => 'Répondre']),
    ];
    $section = ['type' => 'section', 'props' => [
        'id' => 's', 'enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []], 'reveal' => 'none', 'name' => 'Secret editor label',
        'layout' => '1', 'gap' => 'md', 'spaceBefore' => 'md', 'spaceAfter' => 'md', 'background' => 'none', 'width' => 'centered',
        'mobileOrder' => 'normal', 'column1' => $blocks, 'column2' => [], 'column3' => [], 'column4' => [],
    ]];

    return app(BlockValidator::class)->assertValidJson((string) json_encode(['fr' => ['root' => ['props' => ['title' => 'Test']], 'content' => [$section], 'zones' => new stdClass]]));
}

/** @return array<string, mixed> */
function hdPage(TestResponse $response): array
{
    preg_match('#<script[^>]*data-page="app"[^>]*>(.*?)</script>#s', (string) $response->getContent(), $match);

    return json_decode(html_entity_decode($match[1] ?? ''), true, flags: JSON_THROW_ON_ERROR);
}

/** @return array{programme: array<string, mixed>, repondre: array<string, mixed>} data de chaque bloc */
function hdData(TestResponse $response): array
{
    $columns = hdPage($response)['props']['blocks'][0]['columns'][0];

    return ['programme' => $columns[0]['data'], 'repondre' => $columns[1]['data']];
}

function hdSignIn(Wedding $wedding, Household $household): void
{
    $token = app(WeddingContext::class)->run($wedding, function () use ($household): string {
        app(IssueInvitationLink::class)(User::factory()->create(), $household->id);

        return basename((string) parse_url((string) app(RevealInvitationLink::class)($household->id), PHP_URL_PATH));
    });
    test()->get(hdHost($wedding).'/i/'.$token)->assertStatus(303);
}

/** @return list<string> noms des événements du programme */
function hdNames(array $data): array
{
    return array_map(fn (array $event): string => $event['name'], $data['programme']['events']);
}

beforeEach(function (): void {
    config(['inertia.ssr.enabled' => false]);
    $this->withoutVite();
    DemoSite::registerSession();
    $this->ab = TenantAB::fresh();

    $this->ab->inA(function (): void {
        app(SetRsvpDeadline::class)('2027-05-01');
        $this->ceremony = Event::factory()->create(['name' => 'Cérémonie', 'starts_at' => '2027-06-12 15:00:00']);
        $this->secret = Event::factory()->create(['name' => 'Soirée réservée', 'starts_at' => '2027-06-12 22:00:00']);
        $this->undated = Event::factory()->create(['name' => 'Sans date']);
        $everyone = Group::factory()->create(['name' => 'Tous']);
        $inner = Group::factory()->create(['name' => 'Proches']);
        $this->householdA = Household::factory()->create();
        $this->otherA = Household::factory()->create();
        $everyone->people()->attach(Person::factory()->create(['household_id' => $this->householdA->id])->id);
        $everyone->people()->attach(Person::factory()->create(['household_id' => $this->otherA->id])->id);
        $this->personA = Person::query()->where('household_id', $this->householdA->id)->firstOrFail();
        app(InviteGroupToEvent::class)($this->ceremony->id, $everyone->id);
        app(InviteGroupToEvent::class)($this->undated->id, $everyone->id);
        app(InviteGroupToEvent::class)($this->secret->id, $inner->id);
    });
    $this->ab->inB(function (): void {
        app(SetRsvpDeadline::class)('2027-09-09');
        $group = Group::factory()->create(['name' => 'Famille B']);
        $event = Event::factory()->create(['name' => 'Fête de B', 'starts_at' => '2027-08-01 12:00:00']);
        $this->householdB = Household::factory()->create();
        $group->people()->attach(Person::factory()->create(['household_id' => $this->householdB->id])->id);
        app(InviteGroupToEvent::class)($event->id, $group->id);
    });

    app()->instance('tests.site-document', hdDocument());
    $this->ab->actAsA();
});

it('sends an anonymous visitor no event and no deadline', function (): void {
    $response = $this->get(hdHost($this->ab->a).'/demo/session')->assertOk();

    expect(hdData($response))->toBe([
        'programme' => ['timezone' => 'Europe/Zurich', 'events' => []],
        'repondre' => ['deadline' => null, 'open' => true],
    ]);
    foreach (['Cérémonie', 'Soirée réservée', 'Fête de B', '2027-05-01', '2027-09-09'] as $secret) {
        expect((string) $response->getContent())->not->toContain($secret);
    }
});

it('sends a household only its own events (dated ones) and the deadline of its wedding', function (): void {
    hdSignIn($this->ab->a, $this->householdA);
    $response = $this->get(hdHost($this->ab->a).'/demo/session')->assertOk();
    $data = hdData($response);

    expect(hdNames($data))->toBe(['Cérémonie'])
        ->and(array_keys($data['programme']['events'][0]))->toBe(['id', 'name', 'startsAt', 'endsAt', 'venueName', 'venueAddress'])
        ->and($data['repondre'])->toBe(['deadline' => '2027-05-01', 'open' => true]);
    foreach (['Soirée réservée', 'Fête de B', '2027-09-09'] as $secret) {
        expect((string) $response->getContent())->not->toContain($secret);
    }
});

it('shows an event reserved to another group only to the household that an exception invites (m102)', function (): void {
    hdSignIn($this->ab->a, $this->householdA);
    expect(hdNames(hdData($this->get(hdHost($this->ab->a).'/demo/session'))))->not->toContain('Soirée réservée');

    $this->ab->inA(fn () => app(SetPersonEventException::class)($this->secret->id, $this->personA->id, true));

    expect(hdNames(hdData($this->get(hdHost($this->ab->a).'/demo/session'))))->toBe(['Cérémonie', 'Soirée réservée']);

    // L'autre foyer de A n'y gagne rien.
    $this->flushSession();
    hdSignIn($this->ab->a, $this->otherA);
    expect(hdNames(hdData($this->get(hdHost($this->ab->a).'/demo/session'))))->toBe(['Cérémonie']);
});

it('keeps the two weddings apart: the household of B gets only B (A/B)', function (): void {
    app()->forgetScopedInstances();
    hdSignIn($this->ab->b, $this->householdB);
    $response = $this->get(hdHost($this->ab->b).'/demo/session')->assertOk();
    $data = hdData($response);

    expect(hdNames($data))->toBe(['Fête de B'])
        ->and($data['repondre']['deadline'])->toBe('2027-09-09');
    expect((string) $response->getContent())->not->toContain('Cérémonie')->not->toContain('2027-05-01');
});

it('tells a closed deadline apart', function (): void {
    $this->ab->inA(fn () => app(SetRsvpDeadline::class)('2020-01-01'));
    hdSignIn($this->ab->a, $this->householdA);

    expect(hdData($this->get(hdHost($this->ab->a).'/demo/session'))['repondre'])->toBe(['deadline' => '2020-01-01', 'open' => false]);
});

it('gives a partial reload nothing more than a full visit (S8)', function (): void {
    $page = hdPage($this->get(hdHost($this->ab->a).'/demo/session'));
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => $page['version'], 'X-Inertia-Partial-Component' => 'site', 'X-Inertia-Partial-Data' => 'blocks,household,events'];
    $reload = $this->withHeaders($headers)->get(hdHost($this->ab->a).'/demo/session')->assertOk();

    expect(array_keys($reload->json('props')))->toBe(['errors', 'blocks'])
        ->and($reload->json('props.blocks.0.columns.0.0.data.events'))->toBe([])
        ->and($reload->json('props.blocks.0.columns.0.1.data.deadline'))->toBeNull();

    hdSignIn($this->ab->a, $this->householdA);
    $reload = $this->withHeaders($headers)->get(hdHost($this->ab->a).'/demo/session')->assertOk();

    expect(array_keys($reload->json('props')))->toBe(['errors', 'blocks'])
        ->and(array_column($reload->json('props.blocks.0.columns.0.0.data.events'), 'name'))->toBe(['Cérémonie']);
});

it('refuses a viewer whose wedding is not the context (defence in depth, m181)', function (): void {
    $viewer = new GuestViewer($this->ab->b->id, $this->householdA->id, []);

    expect(fn () => app(HouseholdEventsProvider::class)->provide($viewer, []))->toThrow(WeddingContextMismatch::class);
});

it('takes the wedding of the viewer from the session household, not from the context (m181)', function (): void {
    Route::middleware(['wedding.guest', 'web', 'guest.household'])
        ->domain('{slug}.'.config('hosts.guest_domain'))
        ->where(['slug' => config()->string('hosts.slug_pattern')])
        ->get('/demo/viewer', fn (GuestViewerResolver $viewer) => response()->json($viewer()));
    hdSignIn($this->ab->a, $this->householdA);

    $this->get(hdHost($this->ab->a).'/demo/viewer')->assertOk()->assertJson(['weddingId' => $this->ab->a->id, 'householdId' => $this->householdA->id]);
});

it('keeps the venue and the address out of data-page when the block hides them (S8)', function (): void {
    $this->ab->inA(fn () => $this->ceremony->update(['venue' => 'Chez Tante Lise', 'address' => 'Rue Secrète 7']));
    app()->instance('tests.site-document', hdDocument(showVenues: false));
    hdSignIn($this->ab->a, $this->householdA);

    $response = $this->get(hdHost($this->ab->a).'/demo/session')->assertOk();
    $event = hdData($response)['programme']['events'][0];

    expect($event['name'])->toBe('Cérémonie')
        ->and($event['venueName'])->toBe('')
        ->and($event['venueAddress'])->toBe('')
        ->and((string) $response->getContent())->not->toContain('Chez Tante Lise')->not->toContain('Rue Secrète');

    $page = hdPage($response);
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => $page['version'], 'X-Inertia-Partial-Component' => 'site', 'X-Inertia-Partial-Data' => 'blocks'];
    $reload = $this->withHeaders($headers)->get(hdHost($this->ab->a).'/demo/session')->assertOk();

    expect((string) $reload->getContent())->not->toContain('Chez Tante Lise')->not->toContain('Rue Secrète');
});

it('sends the venue and the address when the block shows them', function (): void {
    $this->ab->inA(fn () => $this->ceremony->update(['venue' => 'Chez Tante Lise', 'address' => 'Rue Secrète 7']));
    hdSignIn($this->ab->a, $this->householdA);

    $event = hdData($this->get(hdHost($this->ab->a).'/demo/session'))['programme']['events'][0];

    expect($event['venueName'])->toBe('Chez Tante Lise')->and($event['venueAddress'])->toBe('Rue Secrète 7');
});

it('refuses a viewer of another wedding on the reply block too (m181)', function (): void {
    $viewer = new GuestViewer($this->ab->b->id, $this->householdA->id, []);

    expect(fn () => app(RsvpDeadlineProvider::class)->provide($viewer, []))->toThrow(WeddingContextMismatch::class);
});
