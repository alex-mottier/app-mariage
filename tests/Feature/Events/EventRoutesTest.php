<?php

declare(strict_types=1);

pest()->group('front');

use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Public\Actions\CreateEvent;
use App\Domains\Core\Public\Actions\DeleteEvent;
use App\Domains\Core\Public\Actions\UpdateEvent;
use App\Domains\Core\Public\Data\EventInput;
use App\Domains\Core\Public\OpenStreetMapLink;
use App\Domains\Core\Public\Queries\ListEvents;
use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 27a : événements d'un mariage (CRUD, panneau, lien OpenStreetMap). Mariage du contexte seulement (S5, A/B) ;
 * `events.manage` partout (S9) ; props en DTO sans fuite (S8).
 */

function eventsUrl(string $slug, string $path = ''): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/events'.$path;
}

/** @return array<string, mixed> */
function eventPayload(array $override = []): array
{
    return ['name' => 'Cérémonie', 'venue' => 'Église Saint-Martin', 'address' => 'Rue du Lac 4, 1800 Vevey', 'starts_at' => '2027-06-12T15:00', 'ends_at' => '2027-06-12T16:30', 'rsvp_enabled' => true, ...$override];
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->ab->seed(fn (string $label) => Event::factory()->create(['name' => $label, 'venue' => 'Lieu '.$label]));

    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    $this->event = Event::factory()->create(['name' => 'Repas']);
    $this->ab->actAsA();
});

describe('screen', function (): void {
    it('lists the events of the wedding in day order, as DTOs, with the panel event on demand', function (): void {
        $this->ab->inA(fn () => Event::factory()->create(['name' => 'Brunch', 'starts_at' => '2027-06-13 10:00']));
        $this->ab->inA(fn () => Event::factory()->create(['name' => 'Civil', 'starts_at' => '2027-06-12 11:00']));

        $this->actingAs($this->user)->get(eventsUrl('alpha'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('wedding/events')
                ->where('events.events.0.name', 'Civil')
                ->where('events.events.1.name', 'Brunch')
                ->where('events.events.2.name', 'A')
                ->where('events.events.3.name', 'Repas')
                ->where('events.events.0.startsAt', '2027-06-12T11:00')
                ->where('event', null));

        $this->actingAs($this->user)->get(eventsUrl('alpha', '?panel=event:'.$this->event->id))->assertOk()
            ->assertInertia(fn ($page) => $page->where('event.name', 'Repas'));
    });

    it('exposes only whitelisted fields (S8)', function (): void {
        $this->actingAs($this->user)->get(eventsUrl('alpha'))->assertInertia(fn ($page) => $page
            ->has('events.events.0', fn ($row) => $row->hasAll(['id', 'name', 'venue', 'address', 'startsAt', 'endsAt', 'rsvpEnabled', 'mapUrl'])));
    });

    it('answers 404 to an unknown or malformed panel event', function (): void {
        $this->actingAs($this->user)->get(eventsUrl('alpha', '?panel=event:'.fake()->uuid()))->assertNotFound();
        $this->actingAs($this->user)->get(eventsUrl('alpha', '?panel=event:nope'))->assertNotFound();
    });

    it('ignores a panel that is not a string', function (): void {
        $this->actingAs($this->user)->get(eventsUrl('alpha', '?panel[]=event:x'))->assertOk()->assertInertia(fn ($page) => $page->where('event', null));
    });
});

describe('writes', function (): void {
    it('creates an event in A only and opens its panel', function (): void {
        $response = $this->actingAs($this->user)->post(eventsUrl('alpha'), eventPayload());
        $created = $this->ab->inA(fn () => Event::query()->where('name', 'Cérémonie')->firstOrFail());

        $response->assertRedirect(eventsUrl('alpha', '?panel=event%3A'.$created->id));
        expect($created->venue)->toBe('Église Saint-Martin')
            ->and($created->starts_at?->format('Y-m-d H:i'))->toBe('2027-06-12 15:00')
            ->and($created->rsvp_enabled)->toBeTrue()
            ->and($this->ab->inB(fn () => Event::query()->count()))->toBe(1);
    });

    it('creates several events from their names only', function (): void {
        $this->actingAs($this->user)->post(eventsUrl('alpha', '/batch'), ['names' => ['Civil', ' Vin d’honneur ', 'Brunch']])->assertRedirect(eventsUrl('alpha'));

        expect($this->ab->inA(fn () => Event::query()->pluck('name')->sort()->values()->all()))->toBe(['A', 'Brunch', 'Civil', 'Repas', 'Vin d’honneur'])
            ->and($this->ab->inA(fn () => Event::query()->where('name', 'Civil')->firstOrFail()->starts_at))->toBeNull();
    });

    it('updates and closes the replies', function (): void {
        $this->actingAs($this->user)->put(eventsUrl('alpha', '/'.$this->event->id), eventPayload(['name' => 'Dîner', 'rsvp_enabled' => false, 'starts_at' => null, 'ends_at' => null, 'venue' => '  ']))
            ->assertRedirect(eventsUrl('alpha', '?panel=event%3A'.$this->event->id));

        $event = $this->ab->inA(fn () => Event::query()->findOrFail($this->event->id));

        expect($event->name)->toBe('Dîner')->and($event->rsvp_enabled)->toBeFalse()->and($event->starts_at)->toBeNull()->and($event->venue)->toBeNull();
    });

    it('soft deletes an event', function (): void {
        $this->actingAs($this->user)->delete(eventsUrl('alpha', '/'.$this->event->id))->assertRedirect(eventsUrl('alpha'));

        expect($this->ab->inA(fn () => Event::query()->pluck('name')->all()))->toBe(['A'])
            ->and($this->ab->inA(fn () => Event::withTrashed()->count()))->toBe(2);
    });

    it('validates the fields', function (): void {
        $this->actingAs($this->user);

        $this->post(eventsUrl('alpha'), eventPayload(['name' => '']))->assertSessionHasErrors('name');
        $this->post(eventsUrl('alpha'), eventPayload(['starts_at' => 'demain']))->assertSessionHasErrors('starts_at');
        $this->post(eventsUrl('alpha'), eventPayload(['ends_at' => '2027-06-12T14:00']))->assertSessionHasErrors('ends_at');
        $this->post(eventsUrl('alpha'), eventPayload(['name' => str_repeat('a', 121)]))->assertSessionHasErrors('name');
        $this->post(eventsUrl('alpha'), eventPayload(['starts_at' => '0000-01-01T00:00', 'ends_at' => null]))->assertSessionHasErrors('starts_at');
        $this->post(eventsUrl('alpha'), eventPayload(['starts_at' => '2101-01-01T00:00', 'ends_at' => null]))->assertSessionHasErrors('starts_at');
        $this->post(eventsUrl('alpha'), eventPayload(['starts_at' => null, 'ends_at' => '2027-06-12T14:00']))->assertSessionHasErrors('ends_at');
        $this->post(eventsUrl('alpha'), eventPayload(['starts_at' => '2027-06-12T10:00', 'ends_at' => '0000-01-01T00:00']))->assertSessionHasErrors('ends_at');
        $this->post(eventsUrl('alpha'), eventPayload(['name' => "Nom\0nul"]))->assertSessionHasErrors('name');
        $this->post(eventsUrl('alpha'), eventPayload(['venue' => "Lieu\x07"]))->assertSessionHasErrors('venue');
        $this->post(eventsUrl('alpha'), eventPayload(['address' => "Rue\0 4"]))->assertSessionHasErrors('address');
        $this->post(eventsUrl('alpha', '/batch'), ['names' => []])->assertSessionHasErrors('names');
        $this->post(eventsUrl('alpha', '/batch'), ['names' => ['A', 'A']])->assertSessionHasErrors('names.1');
        $this->post(eventsUrl('alpha', '/batch'), ['names' => array_map(fn (int $i): string => "E$i", range(1, 11))])->assertSessionHasErrors('names');

        expect($this->ab->inA(fn () => Event::query()->count()))->toBe(2);
    });

    it('ignores a wedding_id sent by the client', function (): void {
        $this->actingAs($this->user)->post(eventsUrl('alpha'), eventPayload(['name' => 'Piraté', 'wedding_id' => $this->ab->b->id]));

        expect($this->ab->inA(fn () => Event::query()->where('name', 'Piraté')->count()))->toBe(1)
            ->and($this->ab->inB(fn () => Event::query()->where('name', 'Piraté')->count()))->toBe(0);
    });
});

describe('isolation A/B (S5)', function (): void {
    it('answers 404 to an event of B on every route, never confirms it, and leaves B intact', function (): void {
        $eventB = $this->ab->inB(fn () => Event::query()->firstOrFail());
        $this->actingAs($this->user);

        $this->get(eventsUrl('alpha', '?panel=event:'.$eventB->id))->assertNotFound();
        $this->put(eventsUrl('alpha', '/'.$eventB->id), eventPayload(['name' => 'Piraté']))->assertNotFound();
        $this->delete(eventsUrl('alpha', '/'.$eventB->id))->assertNotFound();

        $this->ab->assertBIntact();
        expect($this->ab->inB(fn () => Event::query()->firstOrFail()->name))->toStartWith('B-');
    });

    it('never shows the events of B in the list of A', function (): void {
        $this->ab->attackOverHttp(fn () => $this->actingAs($this->user)->get(eventsUrl('alpha')));
    });

    it('never reaches B through the Actions and the Query', function (): void {
        $eventB = $this->ab->inB(fn () => Event::query()->firstOrFail());

        $this->ab->attackFromA(fn () => app(ListEvents::class)());
        $this->ab->assertBlocked(fn () => app(UpdateEvent::class)($eventB->id, new EventInput('Piraté')), ModelNotFoundException::class);
        $this->ab->assertBlocked(fn () => app(DeleteEvent::class)($eventB->id), ModelNotFoundException::class);
    });

    it('refuses to read or write events without a wedding context (fail-closed)', function (): void {
        app(WeddingContext::class)->clear();

        expect(fn () => app(ListEvents::class)())->toThrow(MissingWeddingContext::class)
            ->and(fn () => app(CreateEvent::class)(new EventInput('Nouveau')))->toThrow(MissingWeddingContext::class);
    });

    it('creates in the wedding of the context, never elsewhere', function (): void {
        $this->ab->attackFromA(function () {
            app(CreateEvent::class)(new EventInput('Nouveau'));

            return Event::query()->pluck('name')->all();
        });

        expect($this->ab->inB(fn () => Event::query()->pluck('name')->all()))->toHaveCount(1);
    });
});

describe('permissions (S9)', function (): void {
    it('guards every event route with events.manage, and the writes with the guests-write limiter', function (): void {
        $routes = Route::getRoutes();

        foreach (['wedding.events', 'wedding.events.store', 'wedding.events.store-many', 'wedding.events.update', 'wedding.events.destroy'] as $name) {
            expect($routes->getByName($name)?->gatherMiddleware())->toContain('can:events.manage');
        }

        foreach (['wedding.events.store', 'wedding.events.store-many', 'wedding.events.update', 'wedding.events.destroy'] as $name) {
            expect($routes->getByName($name)?->gatherMiddleware())->toContain('throttle:guests-write');
        }
    });

    it('answers 403 to every route without events.manage, and writes nothing', function (): void {
        Gate::define('events.manage', fn (): bool => false);
        $this->actingAs($this->user);

        $this->get(eventsUrl('alpha'))->assertForbidden();
        $this->post(eventsUrl('alpha'), eventPayload())->assertForbidden();
        $this->post(eventsUrl('alpha', '/batch'), ['names' => ['X']])->assertForbidden();
        $this->put(eventsUrl('alpha', '/'.$this->event->id), eventPayload(['name' => 'Piraté']))->assertForbidden();
        $this->delete(eventsUrl('alpha', '/'.$this->event->id))->assertForbidden();

        expect($this->ab->inA(fn () => Event::query()->orderBy('name')->pluck('name')->all()))->toBe(['A', 'Repas']);
    });

    it('is hidden from a visitor', function (): void {
        $this->get(eventsUrl('alpha'))->assertRedirect();
        $this->post(eventsUrl('alpha'), eventPayload())->assertRedirect();
    });
});

describe('OpenStreetMap link', function (): void {
    it('builds a search link from the address, else from the venue, else nothing', function (): void {
        $link = new OpenStreetMapLink;

        expect($link('Église', 'Rue du Lac 4, 1800 Vevey'))->toBe('https://www.openstreetmap.org/search?query=Rue%20du%20Lac%204%2C%201800%20Vevey')
            ->and($link('Château de Chillon', null))->toBe('https://www.openstreetmap.org/search?query=Ch%C3%A2teau%20de%20Chillon')
            ->and($link(' ', ''))->toBeNull()
            ->and($link(null, null))->toBeNull();
    });

    it('encodes anything an author could type, so the link stays on openstreetmap.org', function (): void {
        $url = (new OpenStreetMapLink)(null, '"><script>alert(1)</script>&query=evil#frag');

        expect($url)->toStartWith(OpenStreetMapLink::SEARCH_URL)
            ->and(parse_url((string) $url, PHP_URL_HOST))->toBe('www.openstreetmap.org')
            ->and($url)->not->toContain('<')->not->toContain('#')->not->toContain('&');
    });

    it('gives the link in the props, and none without a place', function (): void {
        $this->ab->inA(fn () => Event::factory()->create(['name' => 'Nulle part']));

        $this->actingAs($this->user)->get(eventsUrl('alpha'))->assertInertia(fn ($page) => $page
            ->where('events.events', fn ($events) => collect($events)->firstWhere('name', 'Nulle part')['mapUrl'] === null));

        $this->ab->inA(fn () => Event::factory()->create(['name' => 'Là', 'address' => 'Rue du Lac 4, Vevey']));

        $this->actingAs($this->user)->get(eventsUrl('alpha'))->assertInertia(fn ($page) => $page
            ->where('events.events', fn ($events) => str_starts_with((string) collect($events)->firstWhere('name', 'Là')['mapUrl'], 'https://www.openstreetmap.org/search?query=')));
    });

    it('never loads a map library or calls a map service from the events code', function (): void {
        $forbidden = '/leaflet|maplibre|mapbox|google\.com\/maps|maps\.googleapis|tile\.openstreetmap|nominatim|geolocation|fetch\(|XMLHttpRequest|<iframe/i';

        foreach (['resources/js/events/event-panel.tsx', 'resources/js/events/event-form.ts', 'resources/js/pages/wedding/events.tsx', 'app/Domains/Core/Public/OpenStreetMapLink.php'] as $file) {
            expect(file_get_contents(base_path($file)))->not->toMatch($forbidden, $file);
        }
    });
});
