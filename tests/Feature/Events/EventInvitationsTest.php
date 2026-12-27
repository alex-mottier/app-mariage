<?php

declare(strict_types=1);

pest()->group('front');

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\Actions\CreateEvent;
use App\Domains\Core\Public\Actions\CreateEvents;
use App\Domains\Core\Public\Actions\DeleteEvent;
use App\Domains\Core\Public\Actions\UpdateEvent;
use App\Domains\Core\Public\Data\EventInput;
use App\Domains\Core\Public\Exceptions\EventLimitReached;
use App\Domains\Core\Public\Queries\ShowEvent;
use App\Domains\Guests\Internal\EventGroupInvitation;
use App\Domains\Guests\Internal\EventPersonException;
use App\Domains\Guests\Public\Actions\ClearPersonEventException;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Domains\Guests\Public\Actions\SetPersonEventException;
use App\Domains\Guests\Public\Actions\UninviteGroupFromEvent;
use App\Domains\Guests\Public\Exceptions\RedundantEventException;
use App\Domains\Guests\Public\Queries\InvitedEvents;
use App\Domains\Guests\Public\Queries\ShowEventInvitations;
use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Support\Tenancy\AdvisoryLock;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 27b : qui est invité à quoi (groupes x événements, exceptions par personne, Query `InvitedEvents`), plus m84 (ids
 * d'événement en minuscules, relus en base) et m87 (plafond d'événements). S5 : A/B sur chaque route, Action et Query ;
 * S9 : `events.manage` partout ; S8 : DTO sans fuite.
 */

function invitationUrl(string $slug, string $eventId, string $groupId): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/events/'.$eventId.'/groups/'.$groupId;
}

/** Les invitations des groupes du test (A porte aussi la ligne semée, hors sujet ici). */
function invitedRows(): array
{
    $mine = Group::query()->whereIn('name', ['Famille', 'Amis'])->pluck('id')->all();

    return EventGroupInvitation::query()->whereIn('group_id', $mine)->get()->map(fn (EventGroupInvitation $row): string => $row->event_id.'|'.$row->group_id)->sort()->values()->all();
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();

    // Une invitation, une exception, un foyer et ses personnes de chaque côté : la grille et la Query n'ont rien à rendre de B.
    $this->ab->seed(function (string $label): Household {
        $event = Event::factory()->create(['name' => $label]);
        $group = Group::factory()->create(['name' => $label]);
        $household = Household::factory()->create(['name' => $label]);
        $person = Person::factory()->create(['first_name' => $label, 'household_id' => $household->id]);
        $group->people()->attach($person->id);

        $invitation = new EventGroupInvitation;
        $invitation->event_id = $event->id;
        $invitation->group_id = $group->id;
        $invitation->save();

        $exception = new EventPersonException;
        $exception->event_id = $event->id;
        $exception->person_id = $person->id;
        $exception->invited = false;
        $exception->save();

        return $household;
    });

    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    $this->ceremony = Event::factory()->create(['name' => 'Cérémonie', 'starts_at' => '2027-06-12 15:00']);
    $this->dinner = Event::factory()->create(['name' => 'Repas', 'starts_at' => '2027-06-12 19:00']);
    $this->family = Group::factory()->create(['name' => 'Famille']);
    $this->friends = Group::factory()->create(['name' => 'Amis']);
    $this->ab->actAsA();
});

describe('invite and uninvite a group', function (): void {
    it('invites a group to an event, once, in A only', function (): void {
        $url = invitationUrl('alpha', $this->ceremony->id, $this->family->id);

        $this->actingAs($this->user)->put($url)->assertRedirect('https://'.config('hosts.app').'/w/alpha/events');
        $this->actingAs($this->user)->put($url)->assertRedirect();

        $row = $this->ab->inA(fn () => EventGroupInvitation::query()->where('group_id', $this->family->id)->firstOrFail());

        expect($row->wedding_id)->toBe($this->ab->a->id)
            ->and($row->event_id)->toBe($this->ceremony->id)
            ->and($this->ab->inA(fn () => invitedRows()))->toHaveCount(1)
            ->and($this->ab->inB(fn () => EventGroupInvitation::query()->count()))->toBe(1);
    });

    it('removes a group from an event, and removing again is harmless', function (): void {
        $this->ab->inA(fn () => app(InviteGroupToEvent::class)($this->ceremony->id, $this->family->id));
        $this->ab->inA(fn () => app(InviteGroupToEvent::class)($this->dinner->id, $this->family->id));
        $url = invitationUrl('alpha', $this->ceremony->id, $this->family->id);

        $this->actingAs($this->user)->delete($url)->assertRedirect();
        $this->actingAs($this->user)->delete($url)->assertRedirect();

        expect($this->ab->inA(fn () => invitedRows()))->toBe([$this->dinner->id.'|'.$this->family->id]);
    });

    it('lowercases and rereads the ids from the database (m84)', function (): void {
        $this->actingAs($this->user)->put(invitationUrl('alpha', strtoupper($this->ceremony->id), strtoupper($this->family->id)))->assertRedirect();

        expect($this->ab->inA(fn () => invitedRows()))->toBe([$this->ceremony->id.'|'.$this->family->id]);

        $this->actingAs($this->user)->delete(invitationUrl('alpha', strtoupper($this->ceremony->id), strtoupper($this->family->id)))->assertRedirect();

        expect($this->ab->inA(fn () => invitedRows()))->toBe([]);
    });

    it('refuses a soft deleted event', function (): void {
        $this->ab->inA(fn () => app(DeleteEvent::class)($this->dinner->id));

        $this->actingAs($this->user)->put(invitationUrl('alpha', $this->dinner->id, $this->family->id))->assertNotFound();
        expect($this->ab->inA(fn () => invitedRows()))->toBe([]);
    });

    it('answers 404 to an unknown or malformed id', function (): void {
        $this->actingAs($this->user)->put(invitationUrl('alpha', fake()->uuid(), $this->family->id))->assertNotFound();
        $this->actingAs($this->user)->put(invitationUrl('alpha', $this->ceremony->id, fake()->uuid()))->assertNotFound();
        $this->actingAs($this->user)->put(invitationUrl('alpha', 'nope', $this->family->id))->assertNotFound();
    });
});

describe('isolation A/B (S5)', function (): void {
    it('answers 404 to an event or a group of B on both routes, in every combination, and leaves B intact', function (): void {
        $eventB = $this->ab->inB(fn () => Event::query()->firstOrFail());
        $groupB = $this->ab->inB(fn () => Group::query()->firstOrFail());
        $this->actingAs($this->user);

        foreach ([[$eventB->id, $groupB->id], [$eventB->id, $this->family->id], [$this->ceremony->id, $groupB->id]] as [$event, $group]) {
            $this->put(invitationUrl('alpha', $event, $group))->assertNotFound();
            $this->delete(invitationUrl('alpha', $event, $group))->assertNotFound();
        }

        $this->ab->assertBIntact();
        expect($this->ab->inA(fn () => invitedRows()))->toBe([])
            ->and($this->ab->inB(fn () => EventGroupInvitation::query()->count()))->toBe(1);
    });

    it('never reaches B through the Actions', function (): void {
        $eventB = $this->ab->inB(fn () => Event::query()->firstOrFail());
        $groupB = $this->ab->inB(fn () => Group::query()->firstOrFail());
        $personB = $this->ab->inB(fn () => Person::query()->firstOrFail());

        $this->ab->assertBlocked(fn () => app(InviteGroupToEvent::class)($eventB->id, $this->family->id), ModelNotFoundException::class);
        $this->ab->assertBlocked(fn () => app(InviteGroupToEvent::class)($this->ceremony->id, $groupB->id), ModelNotFoundException::class);
        $this->ab->assertBlocked(fn () => app(UninviteGroupFromEvent::class)($eventB->id, $groupB->id), ModelNotFoundException::class);
        $this->ab->assertBlocked(fn () => app(SetPersonEventException::class)($eventB->id, $personB->id, true), ModelNotFoundException::class);
        $this->ab->assertBlocked(fn () => app(SetPersonEventException::class)($this->ceremony->id, $personB->id, true), ModelNotFoundException::class);
        $this->ab->assertBlocked(fn () => app(ClearPersonEventException::class)($eventB->id, $personB->id), ModelNotFoundException::class);
        $this->ab->assertBlocked(fn () => app(ClearPersonEventException::class)($this->ceremony->id, $personB->id), ModelNotFoundException::class);
    });

    it('never reads B through the grid and the Query', function (): void {
        $householdB = $this->ab->inB(fn () => Household::query()->firstOrFail());

        $this->ab->attackFromA(fn () => app(ShowEventInvitations::class)());
        $this->ab->assertBlocked(fn () => app(InvitedEvents::class)($householdB->id));
        $this->ab->attackOverHttp(fn () => $this->actingAs($this->user)->get('https://'.config('hosts.app').'/w/alpha/events'));

        expect($this->ab->inA(fn () => app(InvitedEvents::class)($householdB->id)))->toBeNull();
    });

    it('refuses to read or write without a wedding context (fail-closed)', function (): void {
        app(WeddingContext::class)->clear();

        expect(fn () => app(ShowEventInvitations::class)())->toThrow(MissingWeddingContext::class)
            ->and(fn () => app(InvitedEvents::class)(fake()->uuid()))->toThrow(MissingWeddingContext::class)
            ->and(fn () => app(InviteGroupToEvent::class)($this->ceremony->id, $this->family->id))->toThrow(MissingWeddingContext::class)
            ->and(fn () => app(SetPersonEventException::class)($this->ceremony->id, fake()->uuid(), true))->toThrow(MissingWeddingContext::class);
    });

    it('refuses every link across weddings in the database itself (composite keys)', function (): void {
        [$eventB, $groupB, $personB] = $this->ab->inB(fn () => [
            Event::query()->firstOrFail(),
            Group::query()->firstOrFail(),
            Person::query()->firstOrFail(),
        ]);

        $this->ab->inA(function () use ($eventB, $groupB, $personB): void {
            $personA = Person::query()->firstOrFail();

            $invitation = function (string $eventId, string $groupId): callable {
                return function () use ($eventId, $groupId): void {
                    $row = new EventGroupInvitation;
                    $row->event_id = $eventId;
                    $row->group_id = $groupId;
                    $row->save();
                };
            };
            $exception = function (string $eventId, string $personId): callable {
                return function () use ($eventId, $personId): void {
                    $row = new EventPersonException;
                    $row->event_id = $eventId;
                    $row->person_id = $personId;
                    $row->invited = true;
                    $row->save();
                };
            };

            // Chaque insertion refusée dans son propre point de sauvegarde, sinon Postgres annule toute la transaction.
            foreach ([
                'group invitation, event of B' => $invitation($eventB->id, $this->family->id),
                'group invitation, group of B' => $invitation($this->ceremony->id, $groupB->id),
                'person exception, event of B' => $exception($eventB->id, $personA->id),
                'person exception, person of B' => $exception($this->ceremony->id, $personB->id),
            ] as $attempt) {
                expect(fn () => DB::transaction($attempt))->toThrow(QueryException::class);
            }
        });
    });
});

describe('permissions (S9)', function (): void {
    it('guards both routes with events.manage and the guests-write limiter', function (): void {
        foreach (['wedding.events.groups.invite', 'wedding.events.groups.uninvite'] as $name) {
            expect(Route::getRoutes()->getByName($name)?->gatherMiddleware())->toContain('can:events.manage', 'throttle:guests-write');
        }
    });

    it('answers 403 without events.manage, and writes nothing', function (): void {
        Gate::define('events.manage', fn (): bool => false);
        $this->actingAs($this->user);
        $url = invitationUrl('alpha', $this->ceremony->id, $this->family->id);

        $this->put($url)->assertForbidden();
        $this->delete($url)->assertForbidden();
        $this->get('https://'.config('hosts.app').'/w/alpha/events')->assertForbidden();

        expect($this->ab->inA(fn () => invitedRows()))->toBe([]);
    });

    it('hides the routes from a visitor', function (): void {
        $this->put(invitationUrl('alpha', $this->ceremony->id, $this->family->id))->assertRedirect();
    });
});

describe('the grid on the events screen', function (): void {
    it('lists the groups, their size and who is invited to what, as DTOs', function (): void {
        $this->ab->inA(function (): void {
            $this->family->people()->attach(Person::factory()->count(2)->create()->pluck('id'));
            app(InviteGroupToEvent::class)($this->dinner->id, $this->family->id);
        });

        $this->actingAs($this->user)->get('https://'.config('hosts.app').'/w/alpha/events')->assertOk()
            ->assertInertia(fn ($page) => $page->component('wedding/events')
                ->where('invitations.events.0.name', 'Cérémonie')
                ->where('invitations.events.1.name', 'Repas')
                ->where('invitations.groups.1.name', 'Amis')
                ->where('invitations.groups.1.peopleCount', 0)
                ->where('invitations.groups.2.name', 'Famille')
                ->where('invitations.groups.2.peopleCount', 2)
                ->where('invitations.invited.'.$this->family->id, [$this->dinner->id])
                ->has('invitations.groups.2', fn ($row) => $row->hasAll(['id', 'name', 'peopleCount']))
                ->etc());
    });

    it('leaves out soft deleted events and their invitations', function (): void {
        $this->ab->inA(function (): void {
            app(InviteGroupToEvent::class)($this->dinner->id, $this->family->id);
            app(DeleteEvent::class)($this->dinner->id);
        });

        $this->actingAs($this->user)->get('https://'.config('hosts.app').'/w/alpha/events')
            ->assertInertia(fn ($page) => $page->has('invitations.events', 2)->missing('invitations.invited.'.$this->family->id)->etc());
    });
});

describe('InvitedEvents', function (): void {
    beforeEach(function (): void {
        $this->ab->actAsA();
        $this->household = Household::factory()->create();
        $this->anna = Person::factory()->create(['household_id' => $this->household->id]);
        $this->ben = Person::factory()->create(['household_id' => $this->household->id]);
        $this->loner = Person::factory()->create(['household_id' => $this->household->id]);
        $this->family->people()->attach([$this->anna->id, $this->ben->id]);
        $this->friends->people()->attach([$this->ben->id]);
        $this->ab->actAsA();

        $this->invited = fn (): array => $this->ab->inA(function (): array {
            $data = app(InvitedEvents::class)($this->household->id);

            return [array_map(fn ($event) => $event->name, $data->events), $data->eventIdsByPerson];
        });
    });

    it('follows the groups of each person and lists the events of the household in day order', function (): void {
        $this->ab->inA(function (): void {
            app(InviteGroupToEvent::class)($this->dinner->id, $this->family->id);
            app(InviteGroupToEvent::class)($this->ceremony->id, $this->friends->id);
        });

        [$names, $byPerson] = ($this->invited)();

        expect($names)->toBe(['Cérémonie', 'Repas'])
            ->and($byPerson[$this->anna->id])->toBe([$this->dinner->id])
            ->and($byPerson[$this->ben->id])->toBe([$this->ceremony->id, $this->dinner->id])
            ->and($byPerson[$this->loner->id])->toBe([]);
    });

    it('adds a positive exception, also for a person without a group', function (): void {
        $this->ab->inA(fn () => app(SetPersonEventException::class)($this->ceremony->id, $this->loner->id, true));

        [$names, $byPerson] = ($this->invited)();

        expect($names)->toBe(['Cérémonie'])->and($byPerson[$this->loner->id])->toBe([$this->ceremony->id])->and($byPerson[$this->anna->id])->toBe([]);
    });

    it('lets a negative exception win over the group, for that person only', function (): void {
        $this->ab->inA(function (): void {
            app(InviteGroupToEvent::class)($this->dinner->id, $this->family->id);
            app(SetPersonEventException::class)($this->dinner->id, $this->ben->id, false);
        });

        [$names, $byPerson] = ($this->invited)();

        expect($names)->toBe(['Repas'])->and($byPerson[$this->anna->id])->toBe([$this->dinner->id])->and($byPerson[$this->ben->id])->toBe([]);

        $this->ab->inA(fn () => app(SetPersonEventException::class)($this->dinner->id, $this->anna->id, false));

        expect(($this->invited)()[0])->toBe([]);
    });

    it('replaces then clears an exception', function (): void {
        $this->ab->inA(function (): void {
            app(InviteGroupToEvent::class)($this->dinner->id, $this->family->id);
            app(SetPersonEventException::class)($this->dinner->id, $this->ben->id, false);
            app(SetPersonEventException::class)($this->dinner->id, strtoupper($this->ben->id), false);
        });

        expect($this->ab->inA(fn () => EventPersonException::query()->count()))->toBe(2)
            ->and(($this->invited)()[1][$this->ben->id])->toBe([]);

        $this->ab->inA(function (): void {
            app(ClearPersonEventException::class)($this->dinner->id, $this->ben->id);
            app(ClearPersonEventException::class)($this->dinner->id, $this->ben->id);
        });

        expect(($this->invited)()[1][$this->ben->id])->toBe([$this->dinner->id]);
    });

    it('refuses an exception that is the same as the state the groups give, and writes nothing', function (): void {
        $this->ab->inA(function (): void {
            // Son groupe n'invite pas ; Ben, sans groupe invité au dîner : « pas invité » ne change rien.
            expect(fn () => app(SetPersonEventException::class)($this->dinner->id, $this->ben->id, false))->toThrow(RedundantEventException::class);
            expect(fn () => app(SetPersonEventException::class)($this->dinner->id, $this->loner->id, false))->toThrow(RedundantEventException::class);

            app(InviteGroupToEvent::class)($this->dinner->id, $this->family->id);

            // Son groupe invite : « invité » ne change rien.
            expect(fn () => app(SetPersonEventException::class)($this->dinner->id, $this->ben->id, true))->toThrow(RedundantEventException::class);
        });

        expect($this->ab->inA(fn () => EventPersonException::query()->count()))->toBe(1);
    });

    it('ignores deleted events, and an event of another wedding even with a stray invitation', function (): void {
        $this->ab->inA(function (): void {
            app(InviteGroupToEvent::class)($this->dinner->id, $this->family->id);
            app(InviteGroupToEvent::class)($this->ceremony->id, $this->family->id);
            app(DeleteEvent::class)($this->dinner->id);
        });

        expect(($this->invited)()[0])->toBe(['Cérémonie']);
    });

    it('answers null for an unknown, malformed or deleted household', function (): void {
        $this->ab->inA(function (): void {
            expect(app(InvitedEvents::class)(fake()->uuid()))->toBeNull()
                ->and(app(InvitedEvents::class)('nope'))->toBeNull();

            $this->household->delete();

            expect(app(InvitedEvents::class)($this->household->id))->toBeNull();
        });
    });

    it('accepts the household id in any case', function (): void {
        $this->ab->inA(fn () => expect(app(InvitedEvents::class)(strtoupper($this->household->id)))->not->toBeNull());
    });
});

describe('event ids in lowercase (m84)', function (): void {
    it('updates, deletes and shows an event whatever the case of its id', function (): void {
        $upper = strtoupper($this->ceremony->id);

        $this->ab->inA(function () use ($upper): void {
            app(UpdateEvent::class)($upper, new EventInput('Messe'));
            expect(app(ShowEvent::class)($upper)?->name)->toBe('Messe')
                ->and(app(ShowEvent::class)($upper)?->id)->toBe($this->ceremony->id);
            app(DeleteEvent::class)($upper);
            expect(app(ShowEvent::class)($upper))->toBeNull();
        });
    });

    it('opens the panel and saves through the routes with an upper case id', function (): void {
        $base = 'https://'.config('hosts.app').'/w/alpha/events';
        $this->actingAs($this->user);

        $this->get($base.'?panel=event:'.strtoupper($this->ceremony->id))->assertOk()->assertInertia(fn ($page) => $page->where('event.id', $this->ceremony->id));
        $this->put($base.'/'.strtoupper($this->ceremony->id), ['name' => 'Messe', 'rsvp_enabled' => true])->assertRedirect($base.'?panel=event%3A'.$this->ceremony->id);
    });
});

describe('event limit (m87)', function (): void {
    beforeEach(function (): void {
        config(['events.max_per_wedding' => 5]);
        $this->base = 'https://'.config('hosts.app').'/w/alpha/events';
    });

    it('refuses the event that would exceed the limit, and counts neither deleted events nor the other wedding', function (): void {
        $this->ab->inA(function (): void {
            app(CreateEvent::class)(new EventInput('Quatrième'));
            app(CreateEvent::class)(new EventInput('Cinquième'));

            expect(fn () => app(CreateEvent::class)(new EventInput('Sixième')))->toThrow(EventLimitReached::class);

            app(DeleteEvent::class)($this->dinner->id);
            app(CreateEvent::class)(new EventInput('Sixième'));

            expect(Event::query()->count())->toBe(5);
        });

        expect($this->ab->inB(fn () => Event::query()->count()))->toBe(1);
    });

    it('refuses a whole batch that does not fit, writing nothing', function (): void {
        expect(fn () => $this->ab->inA(fn () => app(CreateEvents::class)(['Un', 'Deux', 'Trois'])))->toThrow(EventLimitReached::class)
            ->and($this->ab->inA(fn () => Event::query()->count()))->toBe(3);

        $this->ab->inA(fn () => app(CreateEvents::class)(['Un', 'Deux']));

        expect($this->ab->inA(fn () => Event::query()->count()))->toBe(5);
    });

    it('answers a validation error on the routes', function (): void {
        $this->actingAs($this->user);

        $this->post($this->base.'/batch', ['names' => ['Un', 'Deux', 'Trois']])->assertSessionHasErrors(['names' => 'Ce mariage ne peut pas avoir plus de 5 événements.']);
        $this->post($this->base.'/batch', ['names' => ['Un', 'Deux']])->assertRedirect();
        $this->post($this->base, ['name' => 'Sixième', 'rsvp_enabled' => true])->assertSessionHasErrors(['name' => 'Ce mariage ne peut pas avoir plus de 5 événements.']);

        expect($this->ab->inA(fn () => Event::query()->count()))->toBe(5)
            ->and($this->ab->inB(fn () => Event::query()->count()))->toBe(1);
    });

    it('checks the limit and writes under the advisory lock of its wedding', function (): void {
        $weddingId = $this->ab->a->id;
        $seen = [];
        Event::creating(function () use (&$seen, $weddingId): void {
            $seen[] = AdvisoryLock::isFree($weddingId, 'events');
        });

        $this->ab->inA(fn () => app(CreateEvents::class)(['Un', 'Deux']));

        expect($seen)->toHaveCount(2)->and(array_unique($seen))->toBe([false]);
    })->skip(fn (): bool => DB::connection()->getDriverName() !== 'pgsql', 'The advisory lock needs PostgreSQL (make test-pg).');
});

describe('advisory lock on invitations', function (): void {
    it('writes an invitation and an exception under the advisory lock of the wedding', function (): void {
        $weddingId = $this->ab->a->id;
        $seen = [];
        EventGroupInvitation::creating(function () use (&$seen, $weddingId): void {
            $seen[] = AdvisoryLock::isFree($weddingId, 'event-invitations');
        });
        EventPersonException::creating(function () use (&$seen, $weddingId): void {
            $seen[] = AdvisoryLock::isFree($weddingId, 'event-invitations');
        });

        $this->ab->inA(function (): void {
            app(InviteGroupToEvent::class)($this->ceremony->id, $this->family->id);
            app(SetPersonEventException::class)($this->ceremony->id, Person::factory()->create()->id, true);
        });

        expect($seen)->toHaveCount(2)->and(array_unique($seen))->toBe([false]);
    })->skip(fn (): bool => DB::connection()->getDriverName() !== 'pgsql', 'The advisory lock needs PostgreSQL (make test-pg).');
});
