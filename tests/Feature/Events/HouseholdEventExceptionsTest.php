<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\EventPersonException;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Domains\Guests\Public\Actions\SetPersonEventException;
use App\Domains\Guests\Public\Queries\ShowHouseholdEvents;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 27c : les exceptions par personne dans le panneau d'un foyer (routes `events.manage`, Actions de la tâche 27b) et la
 * section « Événements » du panneau (Query `ShowHouseholdEvents`, prop `householdEvents`). S5 : A/B par HTTP ; S9 : `events.manage` ;
 * S8 : la prop n'existe que pour qui peut gérer les événements.
 */

function exceptionUrl(string $slug, string $eventId, string $personId): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/events/'.$eventId.'/people/'.$personId;
}

function guestsPanelUrl(string $householdId): string
{
    return 'https://'.config('hosts.app').'/w/alpha/guests?panel=household:'.$householdId;
}

/** Les exceptions du mariage courant, `événement|personne|invité`, triées. */
function exceptionRows(): array
{
    return EventPersonException::query()->get()->map(fn (EventPersonException $row): string => $row->event_id.'|'.$row->person_id.'|'.($row->invited ? '1' : '0'))->sort()->values()->all();
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();

    $this->ab->seed(function (string $label): Person {
        $event = Event::factory()->create(['name' => $label]);
        $household = Household::factory()->create(['name' => $label]);
        $person = Person::factory()->create(['first_name' => $label, 'household_id' => $household->id]);

        $exception = new EventPersonException;
        $exception->event_id = $event->id;
        $exception->person_id = $person->id;
        $exception->invited = true;
        $exception->save();

        return $person;
    });

    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    $this->ceremony = Event::factory()->create(['name' => 'Cérémonie', 'starts_at' => '2027-06-12 15:00']);
    $this->dinner = Event::factory()->create(['name' => 'Repas', 'starts_at' => '2027-06-12 19:00']);
    $this->household = Household::factory()->create(['name' => 'Famille Martin']);
    $this->anna = Person::factory()->create(['first_name' => 'Anna', 'household_id' => $this->household->id]);
    $this->ben = Person::factory()->create(['first_name' => 'Ben', 'household_id' => $this->household->id]);
    $this->family = Group::factory()->create(['name' => 'Famille']);
    $this->family->people()->attach([$this->anna->id, $this->ben->id]);
    $this->ab->actAsA();
    $this->baseline = $this->ab->inA(fn () => exceptionRows());
});

describe('set and clear an exception', function (): void {
    it('invites a person despite her group, then clears it, in A only', function (): void {
        $url = exceptionUrl('alpha', $this->dinner->id, $this->anna->id);

        // Le groupe de Anna n'est pas invité au dîner : l'inviter est une vraie exception.
        $this->actingAs($this->user)->put($url, ['invited' => true, 'household' => $this->household->id])
            ->assertRedirect('https://'.config('hosts.app').'/w/alpha/guests?panel='.rawurlencode('household:'.$this->household->id));

        expect($this->ab->inA(fn () => exceptionRows()))->toContain($this->dinner->id.'|'.$this->anna->id.'|1');

        $this->actingAs($this->user)->delete($url)->assertRedirect();
        $this->actingAs($this->user)->delete($url)->assertRedirect();

        expect($this->ab->inA(fn () => exceptionRows()))->toBe($this->baseline)
            ->and($this->ab->inB(fn () => EventPersonException::query()->count()))->toBe(1);
    });

    it('refuses an exception identical to what the groups of the person give, and writes nothing', function (): void {
        $url = exceptionUrl('alpha', $this->dinner->id, $this->anna->id);

        // Le groupe n'invite pas au dîner : « pas invitée » ne change rien.
        $this->actingAs($this->user)->put($url, ['invited' => false])->assertSessionHasErrors(['invited' => __('events.exception_redundant')]);

        // Le groupe invite au dîner : « invitée » ne change rien non plus, « pas invitée » est une vraie exception.
        $this->ab->inA(fn () => app(InviteGroupToEvent::class)($this->dinner->id, $this->family->id));
        $this->actingAs($this->user)->put($url, ['invited' => true])->assertSessionHasErrors(['invited' => __('events.exception_redundant')]);
        expect($this->ab->inA(fn () => exceptionRows()))->toBe($this->baseline);

        $this->actingAs($this->user)->put($url, ['invited' => false])->assertSessionHasNoErrors();
        expect($this->ab->inA(fn () => exceptionRows()))->toContain($this->dinner->id.'|'.$this->anna->id.'|0');
    });

    it('accepts upper case ids and writes the ones read in the database', function (): void {
        $this->actingAs($this->user)->put(exceptionUrl('alpha', strtoupper($this->dinner->id), strtoupper($this->anna->id)), ['invited' => true])->assertRedirect();

        expect($this->ab->inA(fn () => exceptionRows()))->toContain($this->dinner->id.'|'.$this->anna->id.'|1');

        $this->actingAs($this->user)->delete(exceptionUrl('alpha', strtoupper($this->dinner->id), strtoupper($this->anna->id)))->assertRedirect();

        expect($this->ab->inA(fn () => exceptionRows()))->toBe($this->baseline);
    });

    it('requires a boolean invited and a uuid household', function (): void {
        $url = exceptionUrl('alpha', $this->dinner->id, $this->anna->id);

        $this->actingAs($this->user)->put($url, [])->assertSessionHasErrors('invited');
        $this->actingAs($this->user)->put($url, ['invited' => 'maybe'])->assertSessionHasErrors('invited');
        $this->actingAs($this->user)->put($url, ['invited' => true, 'household' => 'nope'])->assertSessionHasErrors('household');

        expect($this->ab->inA(fn () => exceptionRows()))->toBe($this->baseline);

        $this->ab->inA(fn () => app(SetPersonEventException::class)($this->dinner->id, $this->anna->id, true));
        $withException = $this->ab->inA(fn () => exceptionRows());

        $this->actingAs($this->user)->delete($url, ['household' => 'nope'])->assertSessionHasErrors('household');

        expect($withException)->not->toBe($this->baseline)
            ->and($this->ab->inA(fn () => exceptionRows()))->toBe($withException);
    });
});

describe('isolation between weddings (S5)', function (): void {
    it('answers 404 to a person or an event of B, written in upper case or not, and writes nothing', function (): void {
        [$eventB, $personB] = $this->ab->inB(fn () => [Event::query()->firstOrFail(), Person::query()->firstOrFail()]);
        $bBefore = $this->ab->inB(fn () => exceptionRows());

        $this->actingAs($this->user);

        foreach ([$personB->id, strtoupper($personB->id)] as $person) {
            $this->ab->attackOverHttp(fn () => $this->put(exceptionUrl('alpha', $this->dinner->id, $person), ['invited' => true]), expectedStatus: 404);
            $this->ab->attackOverHttp(fn () => $this->put(exceptionUrl('alpha', $eventB->id, $this->anna->id), ['invited' => true]), expectedStatus: 404);
            $this->ab->attackOverHttp(fn () => $this->put(exceptionUrl('alpha', strtoupper($eventB->id), $person), ['invited' => false]), expectedStatus: 404);
            $this->ab->attackOverHttp(fn () => $this->delete(exceptionUrl('alpha', $this->ceremony->id, $person)), expectedStatus: 404);
            $this->ab->attackOverHttp(fn () => $this->delete(exceptionUrl('alpha', strtoupper($eventB->id), strtoupper($personB->id))), expectedStatus: 404);
        }

        expect($this->ab->inA(fn () => exceptionRows()))->toBe($this->baseline)
            ->and($this->ab->inB(fn () => exceptionRows()))->toBe($bBefore);
    });

    it('hides the wedding of B from a member of A (404, no oracle)', function (): void {
        [$eventB, $personB] = $this->ab->inB(fn () => [Event::query()->firstOrFail(), Person::query()->firstOrFail()]);

        $this->actingAs($this->user)->put(exceptionUrl('beta', $eventB->id, $personB->id), ['invited' => false])->assertNotFound();

        expect($this->ab->inB(fn () => EventPersonException::query()->where('invited', false)->count()))->toBe(0);
    });

    it('never shows a household of B in the panel, and answers 404 like an unknown one', function (): void {
        $householdB = $this->ab->inB(fn () => Household::query()->firstOrFail());

        $this->actingAs($this->user);
        $this->ab->attackOverHttp(fn () => $this->get(guestsPanelUrl($householdB->id)), expectedStatus: 404);
        $this->ab->attackOverHttp(fn () => $this->get(guestsPanelUrl(strtoupper($householdB->id))), expectedStatus: 404);
        $this->ab->inA(fn () => expect(app(ShowHouseholdEvents::class)($householdB->id))->toBeNull());
    });
});

describe('permissions (S9, S8)', function (): void {
    it('guards both routes with events.manage and the guests-write limiter', function (): void {
        foreach (['wedding.events.people.except', 'wedding.events.people.clear'] as $name) {
            expect(Route::getRoutes()->getByName($name)?->gatherMiddleware())->toContain('can:events.manage', 'throttle:guests-write');
        }
    });

    it('answers 403 without events.manage, and writes nothing', function (): void {
        Gate::define('events.manage', fn (): bool => false);
        $this->actingAs($this->user);
        $url = exceptionUrl('alpha', $this->dinner->id, $this->anna->id);

        $this->put($url, ['invited' => true])->assertForbidden();
        $this->delete($url)->assertForbidden();

        expect($this->ab->inA(fn () => exceptionRows()))->toBe($this->baseline);
    });

    it('sends a visitor to the login', function (): void {
        $this->put(exceptionUrl('alpha', $this->dinner->id, $this->anna->id), ['invited' => true])->assertRedirect();
        expect($this->ab->inA(fn () => exceptionRows()))->toBe($this->baseline);
    });

    it('gives the section to events.manage only', function (): void {
        $this->actingAs($this->user)->get(guestsPanelUrl($this->household->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canManageEvents', true)->has('householdEvents.events', 3));

        Gate::define('events.manage', fn (): bool => false);

        $this->actingAs($this->user)->get(guestsPanelUrl($this->household->id))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canManageEvents', false)->where('householdEvents', null));
    });
});

describe('the section data', function (): void {
    it('lists every event, who is invited and the exceptions, for this household only', function (): void {
        $this->ab->inA(function (): void {
            app(InviteGroupToEvent::class)($this->dinner->id, $this->family->id);
            app(SetPersonEventException::class)($this->dinner->id, $this->ben->id, false);
            app(SetPersonEventException::class)($this->ceremony->id, $this->anna->id, true);
        });

        $data = $this->ab->inA(fn () => app(ShowHouseholdEvents::class)(strtoupper($this->household->id)));

        expect(array_map(fn ($event): string => $event->name, $data->events))->toBe(['Cérémonie', 'Repas', 'A'])
            ->and($data->eventIdsByPerson[$this->anna->id])->toBe([$this->ceremony->id, $this->dinner->id])
            ->and($data->eventIdsByPerson[$this->ben->id])->toBe([])
            ->and(array_map(fn ($row): string => $row->eventId.'|'.$row->personId.'|'.($row->invited ? '1' : '0'), $data->exceptions))
            ->toEqualCanonicalizing([$this->dinner->id.'|'.$this->ben->id.'|0', $this->ceremony->id.'|'.$this->anna->id.'|1']);
    });

    it('answers null for an unknown or malformed household', function (): void {
        $this->ab->inA(function (): void {
            expect(app(ShowHouseholdEvents::class)(fake()->uuid()))->toBeNull()
                ->and(app(ShowHouseholdEvents::class)('nope'))->toBeNull();
        });
    });
});
