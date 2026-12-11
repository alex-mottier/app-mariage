<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Internal\EventGroupInvitation;
use App\Domains\Guests\Internal\HouseholdCreation;
use App\Domains\Guests\Public\Actions\CreateHousehold;
use App\Domains\Guests\Public\Actions\CreatePerson;
use App\Domains\Guests\Public\Actions\SetPersonEventException;
use App\Domains\Guests\Public\Actions\SetPlusOneAllowance;
use App\Domains\Guests\Public\Actions\UpdateHousehold;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Data\HouseholdMemberInput;
use App\Domains\Guests\Public\Data\PersonInput;
use App\Domains\Guests\Public\Exceptions\GuestsEditRefused;
use App\Domains\Guests\Public\Exceptions\HouseholdFull;
use App\Domains\Guests\Public\Exceptions\PlusOneRefused;
use App\Domains\Guests\Public\Exceptions\RedundantEventException;
use App\Domains\Guests\Public\Queries\InvitedEvents;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 32c1 : le +1 côté serveur. Droit par personne (`SetPlusOneAllowance`, `guests.edit`, journal sans nom), lien vers la
 * personne qui l'amène (même foyer, un seul +1, imposés par la base), événements calculés depuis celle qui l'amène, accord dès
 * la création, m166 et m167. S5 : A/B partout.
 */

/** Pose le lien d'un +1 comme le fera la saisie de l'invité (32d) : par le modèle, hors toute demande. */
function makePlusOne(Person $bringer, string $first = 'Paul'): Person
{
    $plusOne = new Person;
    $plusOne->fill(['first_name' => $first, 'kind' => PersonKind::Adult]);
    $plusOne->household_id = $bringer->household_id;
    $plusOne->plus_one_of = $bringer->id;
    $plusOne->save();

    return $plusOne;
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->ab->seed(function (string $label): Person {
        return Person::factory()->create(['first_name' => $label]);
    });
    $this->personB = $this->ab->inB(fn () => Person::query()->firstOrFail());

    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    $this->household = Household::factory()->create(['name' => 'Martin']);
    $this->marie = Person::factory()->create(['first_name' => 'Marie', 'household_id' => $this->household->id]);
    $this->ceremony = Event::factory()->create(['name' => 'Cérémonie', 'starts_at' => '2027-06-12 15:00']);
    $this->dinner = Event::factory()->create(['name' => 'Repas', 'starts_at' => '2027-06-12 19:00']);
    $this->family = Group::factory()->create(['name' => 'Famille']);
    $this->ab->actAsA();
});

describe('SetPlusOneAllowance', function (): void {
    it('grants and withdraws the allowance, auditing the fact without any name', function (): void {
        app(SetPlusOneAllowance::class)($this->user, $this->marie->id, true);

        expect($this->marie->fresh()->plus_one_allowed)->toBeTrue();

        app(SetPlusOneAllowance::class)($this->user, $this->marie->id, false);

        $events = AuditEvent::query()->where('action', AuditAction::PlusOneAllowanceSet->value)->orderBy('id')->get();

        expect($this->marie->fresh()->plus_one_allowed)->toBeFalse()
            ->and($events->map(fn (AuditEvent $event) => $event->meta)->all())->toBe([['allowed' => true], ['allowed' => false]])
            ->and($events->first()->subject_id)->toBe($this->marie->id)
            ->and(json_encode($events->map->getAttributes()->all()))->not->toContain('Marie');
    });

    it('writes and audits nothing when nothing changes', function (): void {
        app(SetPlusOneAllowance::class)($this->user, $this->marie->id, false);

        expect(AuditEvent::query()->where('action', AuditAction::PlusOneAllowanceSet->value)->count())->toBe(0);
    });

    it('refuses an actor without guests.edit', function (): void {
        expect(fn () => app(SetPlusOneAllowance::class)(User::factory()->create(), $this->marie->id, true))->toThrow(GuestsEditRefused::class)
            ->and($this->marie->fresh()->plus_one_allowed)->toBeFalse();
    });

    it('refuses to withdraw the allowance while the plus-one exists, and leaves both untouched', function (): void {
        app(SetPlusOneAllowance::class)($this->user, $this->marie->id, true);
        $plusOne = makePlusOne($this->marie->fresh());

        expect(fn () => app(SetPlusOneAllowance::class)($this->user, $this->marie->id, false))->toThrow(PlusOneRefused::class)
            ->and($this->marie->fresh()->plus_one_allowed)->toBeTrue()
            ->and(Person::query()->whereKey($plusOne->id)->exists())->toBeTrue();
    });

    it('refuses to give a plus-one to a plus-one', function (): void {
        $plusOne = makePlusOne($this->marie);

        expect(fn () => app(SetPlusOneAllowance::class)($this->user, $plusOne->id, true))->toThrow(PlusOneRefused::class);
    });

    it('answers not found for an unknown or malformed person', function (string $id): void {
        expect(fn () => app(SetPlusOneAllowance::class)($this->user, $id, true))->toThrow(ModelNotFoundException::class);
    })->with(['0198a1b2-0000-7000-8000-000000000000', 'not-a-uuid']);

    it('cannot reach a person of wedding B (S5)', function (): void {
        $this->ab->assertBlocked(fn () => app(SetPlusOneAllowance::class)($this->user, $this->personB->id, false), ModelNotFoundException::class);
    });
});

describe('constraints of the link', function (): void {
    it('refuses a plus-one in another household', function (): void {
        $other = Person::factory()->create(['household_id' => Household::factory()->create()->id]);
        $plusOne = Person::factory()->make(['household_id' => $this->household->id]);
        $plusOne->plus_one_of = $other->id;

        expect(fn () => $plusOne->save())->toThrow(QueryException::class);
    });

    it('refuses a second plus-one for the same person', function (): void {
        makePlusOne($this->marie);

        expect(fn () => makePlusOne($this->marie, 'Luc'))->toThrow(QueryException::class);
    });

    it('refuses a plus-one pointing at a person of another wedding', function (): void {
        $plusOne = Person::factory()->make(['household_id' => $this->household->id]);
        $plusOne->plus_one_of = $this->personB->id;

        expect(fn () => $plusOne->save())->toThrow(QueryException::class);
    });

    it('cannot be set by mass assignment', function (): void {
        $person = new Person;
        $person->fill(['first_name' => 'X', 'plus_one_allowed' => true, 'plus_one_of' => $this->marie->id]);

        expect($person->plus_one_allowed)->toBeFalsy()
            ->and($person->plus_one_of)->toBeNull();
    });

    it('counts the plus-one in the household ceiling', function (): void {
        config(['guests.max_household_members' => 2]);
        makePlusOne($this->marie);

        expect(fn () => app(CreatePerson::class)($this->user, new PersonInput('Zoé', null, PersonKind::Child, null, null, $this->household->id)))->toThrow(HouseholdFull::class);
    });
});

describe('events computed from the person who brings the plus-one', function (): void {
    beforeEach(function (): void {
        $this->family->people()->attach($this->marie->id);
        foreach ([$this->ceremony, $this->dinner] as $event) {
            $invitation = new EventGroupInvitation;
            $invitation->event_id = $event->id;
            $invitation->group_id = $this->family->id;
            $invitation->save();
        }
        $this->plusOne = makePlusOne($this->marie);
        $this->eventsOf = fn (Person $person): array => (app(InvitedEvents::class)($this->household->id))->eventIdsByPerson[$person->id];
    });

    it('invites the plus-one to exactly the events of the person who brings them, without any copy', function (): void {
        expect(($this->eventsOf)($this->plusOne))->toBe(($this->eventsOf)($this->marie))->toHaveCount(2);

        $invitation = EventGroupInvitation::query()->where('event_id', $this->dinner->id)->firstOrFail();
        $invitation->delete();

        expect(($this->eventsOf)($this->plusOne))->toBe([$this->ceremony->id])
            ->and(array_keys(app(InvitedEvents::class)($this->household->id)->eventIdsByPerson))->toBe(collect([$this->marie->id, $this->plusOne->id])->sort()->values()->all());
    });

    it('follows an exception on the person who brings them', function (): void {
        app(SetPersonEventException::class)($this->dinner->id, $this->marie->id, false);

        expect(($this->eventsOf)($this->plusOne))->toBe([$this->ceremony->id]);
    });

    it('keeps an exception of its own on the plus-one', function (): void {
        app(SetPersonEventException::class)($this->dinner->id, $this->plusOne->id, false);

        expect(($this->eventsOf)($this->plusOne))->toBe([$this->ceremony->id])
            ->and(($this->eventsOf)($this->marie))->toHaveCount(2);
    });

    it('refuses an exception on the plus-one that only repeats what they already inherit', function (): void {
        expect(fn () => app(SetPersonEventException::class)($this->dinner->id, $this->plusOne->id, true))->toThrow(RedundantEventException::class);
    });

    it('gives nothing to a plus-one whose person is not invited anywhere', function (): void {
        $this->family->people()->detach($this->marie->id);

        expect(($this->eventsOf)($this->plusOne))->toBe([]);
    });
});

describe('allowance at creation', function (): void {
    it('grants the allowance with a new guest, in the same transaction, audited', function (): void {
        $id = app(CreatePerson::class)($this->user, new PersonInput('Léa', null, PersonKind::Adult, null, null, null, [], [], true));

        expect(Person::query()->findOrFail($id)->plus_one_allowed)->toBeTrue()
            ->and(AuditEvent::query()->where('action', AuditAction::PlusOneAllowanceSet->value)->where('subject_id', $id)->count())->toBe(1);
    });

    it('grants it per member of a new household', function (): void {
        $id = app(CreateHousehold::class)(new HouseholdInput('Bernard', null, null, [
            new HouseholdMemberInput(null, 'Hugo', null, PersonKind::Adult, null, null, [], [], true),
            new HouseholdMemberInput(null, 'Ana', null, PersonKind::Adult, null, null),
        ]), $this->user);

        expect(Household::query()->findOrFail($id)->people()->orderBy('first_name')->pluck('plus_one_allowed', 'first_name')->all())->toBe(['Ana' => false, 'Hugo' => true]);
    });

    it('grants it to a member added while updating a household, and leaves an existing member alone when it is not sent', function (): void {
        $existing = new HouseholdMemberInput($this->marie->id, 'Marie', null, PersonKind::Adult, null, null);
        $added = new HouseholdMemberInput(null, 'Paul', null, PersonKind::Adult, null, null, [], [], true);

        app(UpdateHousehold::class)($this->user, $this->household->id, new HouseholdInput('Martin', null, null, [$existing, $added], [$this->marie->id]));

        expect($this->marie->fresh()->plus_one_allowed)->toBeFalse()
            ->and(Person::query()->where('first_name', 'Paul')->firstOrFail()->plus_one_allowed)->toBeTrue();
    });

    it('creates nothing when the allowance is refused', function (): void {
        $stranger = User::factory()->create();
        $people = Person::query()->count();

        expect(fn () => app(CreatePerson::class)($stranger, new PersonInput('Léa', null, PersonKind::Adult, null, null, null, [], [], true)))->toThrow(GuestsEditRefused::class)
            ->and(Person::query()->count())->toBe($people);
    });
});

describe('m167: CreateHousehold checks guests.edit itself', function (): void {
    it('refuses an actor without guests.edit, writing nothing', function (): void {
        $households = Household::query()->count();

        expect(fn () => app(CreateHousehold::class)(new HouseholdInput('Bernard', null, null, [new HouseholdMemberInput(null, 'Hugo', null, PersonKind::Adult, null, null)]), User::factory()->create()))->toThrow(GuestsEditRefused::class)
            ->and(Household::query()->count())->toBe($households);
    });

    it('lets the import write through its internal path, without an actor', function (): void {
        $id = app(HouseholdCreation::class)(new HouseholdInput('Bernard', null, null, [new HouseholdMemberInput(null, 'Hugo', null, PersonKind::Adult, null, null)]));

        expect(Household::query()->findOrFail($id)->people()->count())->toBe(1);
    });
});

describe('m166: the origin of a refusal decides the status', function (): void {
    it('refuses a missing guests.edit with GuestsEditRefused (403), even when groups are sent, never a group refusal', function (): void {
        $stranger = User::factory()->create();
        $input = new PersonInput('Marie', null, PersonKind::Adult, null, null, null, [$this->family->id]);

        expect(fn () => app(CreatePerson::class)($stranger, $input))->toThrow(GuestsEditRefused::class);
    });
});
