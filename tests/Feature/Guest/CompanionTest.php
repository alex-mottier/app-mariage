<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Internal\AccessLog;
use App\Domains\Guests\Internal\Attendance;
use App\Domains\Guests\Internal\RsvpSubmission;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Domains\Guests\Public\Actions\SetRsvpDeadline;
use App\Domains\Guests\Public\Actions\UpdateHousehold;
use App\Domains\Guests\Public\Data\AttendanceStatus;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Data\HouseholdMemberInput;
use App\Domains\Guests\Public\Queries\InvitedEvents;
use App\Domains\Guests\Public\Queries\ListGuests;
use App\Domains\Guests\Public\Queries\ShowHouseholdRsvp;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 32d : le +1 saisi par l'invité sur l'écran « Répondre » (S3, S5, S4, m170, m171). Le foyer vient de la session, la personne
 * qui amène le +1 est cherchée dans ce foyer, tous les contrôles se font sous verrou, un refus n'écrit rien. Un seul envoi : l'accompagnant
 * part avec les réponses (`POST /repondre`, `companions`), dans la même transaction.
 */

const CP_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';

function cpHost(Wedding $wedding): string
{
    return 'https://'.$wedding->slug.'.'.config('hosts.guest_domain');
}

function cpInA(Closure $callback): mixed
{
    return test()->ab->inA($callback);
}

/**
 * Un envoi complet : la réponse « oui » d'Anna à la cérémonie, et l'accompagnant de `$bringer` (il vient, ou non).
 *
 * @return array<string, mixed>
 */
function cpBody(Person $bringer, string $first = 'Paul', ?string $last = 'Durand', bool $coming = true): array
{
    return [
        'answers' => [['personId' => test()->anna->id, 'eventId' => test()->ceremony->id, 'attending' => true]],
        'companions' => [['personId' => $bringer->id, 'coming' => $coming] + ($coming ? ['firstName' => $first, 'lastName' => $last] : [])],
    ];
}

/** @return array<string, string> l'erreur d'un accompagnant refusé, sur le champ de la personne qui l'amène */
function cpRefusal(Person|string $bringer, string $reason): array
{
    return ['companions.'.($bringer instanceof Person ? $bringer->id : $bringer) => $reason];
}

function cpSignIn(): void
{
    test()->get(test()->entry, ['User-Agent' => CP_SAFARI])->assertStatus(303);
}

function cpPlusOne(Person $bringer): ?Person
{
    return cpInA(fn () => Person::query()->where('plus_one_of', $bringer->id)->first());
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->a = $this->ab->a;
    $this->ab->actAsA();

    $this->ceremony = Event::factory()->create(['name' => 'Cérémonie', 'starts_at' => '2027-06-12 15:00']);
    $this->dinner = Event::factory()->create(['name' => 'Repas', 'starts_at' => '2027-06-12 19:00']);
    $this->household = Household::factory()->create(['name' => 'Famille Martin']);
    $this->anna = Person::factory()->create(['first_name' => 'Anna', 'household_id' => $this->household->id, 'plus_one_allowed' => true]);
    $this->ben = Person::factory()->create(['first_name' => 'Ben', 'household_id' => $this->household->id]);
    $this->stranger = Person::factory()->create(['first_name' => 'Zoé', 'household_id' => Household::factory()->create(['name' => 'Famille Autre'])->id, 'plus_one_allowed' => true]);
    $family = Group::factory()->create(['name' => 'Famille']);
    $family->people()->attach([$this->anna->id, $this->ben->id, $this->stranger->id]);

    foreach ([$this->ceremony, $this->dinner] as $event) {
        app(InviteGroupToEvent::class)($event->id, $family->id);
    }

    app(IssueInvitationLink::class)(User::factory()->create(), $this->household->id);
    $token = basename((string) parse_url((string) app(RevealInvitationLink::class)($this->household->id), PHP_URL_PATH));
    $this->entry = cpHost($this->a).'/i/'.$token;
    $this->url = cpHost($this->a).'/repondre';
    $this->ab->actAsA();
});

describe('adding a companion', function (): void {
    it('creates a plus-one of the household of the session, invited to the events of the person who brings them', function (): void {
        cpSignIn();

        $this->post($this->url, cpBody($this->anna))->assertStatus(303)->assertRedirect(cpHost($this->a).'/repondre');

        $plusOne = cpPlusOne($this->anna);
        expect($plusOne)->toBeInstanceOf(Person::class)
            ->and($plusOne->first_name)->toBe('Paul')
            ->and($plusOne->last_name)->toBe('Durand')
            ->and($plusOne->household_id)->toBe($this->household->id)
            ->and($plusOne->plus_one_allowed)->toBeFalse()
            ->and(cpInA(fn () => app(InvitedEvents::class)($this->household->id)->eventIdsByPerson[$plusOne->id]))->toBe(cpInA(fn () => app(InvitedEvents::class)($this->household->id)->eventIdsByPerson[$this->anna->id]));
    });

    it('shows the plus-one in the recap with yes by default, and the companion form data', function (): void {
        cpSignIn();
        $this->post($this->url, cpBody($this->anna, 'Paul', null))->assertStatus(303);

        $form = cpInA(fn () => app(ShowHouseholdRsvp::class)($this->household->id));
        $names = array_map(fn ($person) => $person->firstName, $form->people);

        expect($names)->toContain('Paul')
            ->and(collect($form->people)->firstWhere('firstName', 'Paul')->answers[0]->status)->toBe(AttendanceStatus::Yes)
            ->and($form->companions)->toHaveCount(1)
            ->and($form->companions[0]->personId)->toBe($this->anna->id)
            ->and($form->companions[0]->firstName)->toBe('Paul')
            ->and($form->companions[0]->lastName)->toBeNull();
    });

    it('lets the household answer for the plus-one, who then counts in the guest list of the back-office', function (): void {
        cpSignIn();
        $this->post($this->url, cpBody($this->anna))->assertStatus(303);
        $plusOne = cpPlusOne($this->anna);

        $this->post($this->url, ['answers' => [['personId' => $plusOne->id, 'eventId' => $this->ceremony->id, 'attending' => false]]])->assertStatus(303);

        expect(cpInA(fn () => Attendance::query()->where('person_id', $plusOne->id)->count()))->toBe(2)
            ->and(cpInA(fn () => Attendance::query()->where('person_id', $plusOne->id)->where('event_id', $this->ceremony->id)->value('status')))->toBe(AttendanceStatus::No)
            ->and(cpInA(fn () => collect(app(ListGuests::class)()->people)->pluck('name')->all()))->toContain('Paul Durand');
    });

    it('records yes for every open event of a new plus-one in the same send, and keeps the answers of the others', function (): void {
        cpSignIn();

        $this->post($this->url, ['answers' => [['personId' => $this->anna->id, 'eventId' => $this->ceremony->id, 'attending' => false]]] + cpBody($this->anna))->assertStatus(303);

        $plusOne = cpPlusOne($this->anna);
        expect(cpInA(fn () => Attendance::query()->where('person_id', $plusOne->id)->pluck('status', 'event_id')->all()))->toBe([$this->ceremony->id => AttendanceStatus::Yes, $this->dinner->id => AttendanceStatus::Yes])
            ->and(cpInA(fn () => Attendance::query()->where('person_id', $this->anna->id)->pluck('status')->all()))->toHaveCount(1);
    });

    it('cancels the whole send when the companion is refused: no answer, no plus-one', function (): void {
        cpSignIn();

        $this->post($this->url, cpBody($this->anna, '<b>Paul</b>'))->assertStatus(302)->assertSessionHasErrors(cpRefusal($this->anna, 'name'));

        expect(cpPlusOne($this->anna))->toBeNull()
            ->and(cpInA(fn () => Attendance::query()->count()))->toBe(0)
            ->and(cpInA(fn () => RsvpSubmission::query()->count()))->toBe(0);
    });

    it('cancels the new plus-one when an answer of the same send is refused', function (): void {
        cpSignIn();
        $body = cpBody($this->anna);
        $body['answers'][] = ['personId' => $this->ben->id, 'eventId' => (string) Str::uuid(), 'attending' => true];

        $this->post($this->url, $body)->assertStatus(302)->assertSessionHasErrors('answers');

        expect(cpPlusOne($this->anna))->toBeNull()->and(cpInA(fn () => Attendance::query()->count()))->toBe(0);
    });

    it('refuses a missing first name on the field of the person, and the same bringer twice', function (): void {
        cpSignIn();
        $body = cpBody($this->anna);
        $body['companions'][0]['firstName'] = '';

        $this->post($this->url, $body)->assertStatus(302)->assertSessionHasErrors('companions.0.firstName');

        $twice = cpBody($this->anna);
        $twice['companions'][] = $twice['companions'][0];
        $this->post($this->url, $twice)->assertStatus(302)->assertSessionHasErrors(cpRefusal($this->anna, 'refused'));

        expect(cpPlusOne($this->anna))->toBeNull();
    });

    it('refuses a plus-one for a person invited to no event', function (): void {
        cpInA(function (): void {
            $loner = Person::factory()->create(['first_name' => 'Léo', 'household_id' => $this->household->id, 'plus_one_allowed' => true]);
            $this->loner = $loner;
        });
        cpSignIn();

        $this->post($this->url, cpBody($this->loner))->assertStatus(302)->assertSessionHasErrors(cpRefusal($this->loner, 'refused'));

        expect(cpPlusOne($this->loner))->toBeNull()->and(cpInA(fn () => Attendance::query()->count()))->toBe(0);
    });

    it('keeps the household answering in two taps when nothing changes', function (): void {
        cpSignIn();
        $this->post($this->url, ['answers' => [['personId' => $this->anna->id, 'eventId' => $this->ceremony->id, 'attending' => true]]])->assertStatus(303);

        expect(cpInA(fn () => Person::query()->count()))->toBe(3);
    });

    it('notes the change in the access log without any name', function (): void {
        cpSignIn();
        $this->post($this->url, cpBody($this->anna, 'Paul', 'Durand'))->assertStatus(303);

        expect(cpInA(fn () => AccessLog::query()->get()->map(fn ($row) => json_encode($row->getAttributes()))->implode(' ')))->not->toContain('Paul')->not->toContain('Durand');
    });

    it('trims and collapses spaces, and the last name is optional', function (): void {
        cpSignIn();
        $this->post($this->url, cpBody($this->anna, "  Paul \t  Émile ", '   '))->assertStatus(303);

        $plusOne = cpPlusOne($this->anna);
        expect($plusOne->first_name)->toBe('Paul Émile')->and($plusOne->last_name)->toBeNull();
    });

    it('refuses a name that is not plain text, empty or too long, and writes nothing', function (string $first, ?string $last): void {
        cpSignIn();

        $this->post($this->url, cpBody($this->anna, $first, $last))->assertStatus(302)->assertSessionHasErrors();

        expect(cpPlusOne($this->anna))->toBeNull();
    })->with([
        'html' => ['<b>Paul</b>', null],
        'script in last name' => ['Paul', '<script>alert(1)</script>'],
        'control character' => ["Pa\x00ul", null],
        'blank first name' => ['   ', null],
        'empty first name' => ['', null],
        'first name too long' => [str_repeat('a', 101), null],
        'last name too long' => ['Paul', str_repeat('a', 101)],
    ]);
});

describe('changing and removing', function (): void {
    it('renames the existing plus-one without creating a duplicate', function (): void {
        cpSignIn();
        $this->post($this->url, cpBody($this->anna, 'Paul', null))->assertStatus(303);
        $first = cpPlusOne($this->anna);

        $this->post($this->url, cpBody($this->anna, 'Pierre', 'Dupont'))->assertStatus(303);

        $second = cpPlusOne($this->anna);
        expect($second->id)->toBe($first->id)->and($second->first_name)->toBe('Pierre')->and($second->last_name)->toBe('Dupont')
            ->and(cpInA(fn () => Person::query()->count()))->toBe(4);
    });

    it('removes the plus-one and the answers when the person comes alone, then accepts a new one (m170)', function (): void {
        cpSignIn();
        $this->post($this->url, cpBody($this->anna))->assertStatus(303);
        $plusOne = cpPlusOne($this->anna);
        expect(cpInA(fn () => Attendance::query()->where('person_id', $plusOne->id)->count()))->toBe(2);

        $this->post($this->url, cpBody($this->anna, coming: false))->assertStatus(303);

        expect(cpPlusOne($this->anna))->toBeNull()
            ->and(cpInA(fn () => Person::query()->whereKey($plusOne->id)->exists()))->toBeFalse()
            ->and(cpInA(fn () => Person::withTrashed()->find($plusOne->id)->plus_one_of))->toBeNull()
            ->and(cpInA(fn () => Attendance::query()->where('person_id', $plusOne->id)->count()))->toBe(0);

        $this->post($this->url, cpBody($this->anna, 'Marc', null))->assertStatus(303);

        expect(cpPlusOne($this->anna)->first_name)->toBe('Marc');
    });

    it('accepts a new plus-one after the couple removed the previous one with UpdateHousehold (A1, m170)', function (): void {
        cpSignIn();
        $this->post($this->url, cpBody($this->anna))->assertStatus(303);
        $removed = cpPlusOne($this->anna);
        $user = cpInA(fn () => Membership::factory()->create()->user);

        cpInA(fn () => app(UpdateHousehold::class)($user, $this->household->id, new HouseholdInput('Famille Martin', null, null, [
            new HouseholdMemberInput($this->anna->id, 'Anna', null, PersonKind::Adult, null, null),
            new HouseholdMemberInput($this->ben->id, 'Ben', null, PersonKind::Adult, null, null),
        ], [$this->anna->id, $this->ben->id, $removed->id])));

        expect(cpPlusOne($this->anna))->toBeNull()
            ->and(cpInA(fn () => Person::withTrashed()->find($removed->id)->trashed()))->toBeTrue();

        $this->post($this->url, cpBody($this->anna, 'Marc', null))->assertStatus(303);

        expect(cpPlusOne($this->anna)->first_name)->toBe('Marc')->and(cpPlusOne($this->anna)->id)->not->toBe($removed->id);
    });

    it('does nothing when there is no plus-one to remove', function (): void {
        cpSignIn();

        $this->post($this->url, cpBody($this->anna, coming: false))->assertStatus(303);

        expect(cpInA(fn () => Person::query()->count()))->toBe(3);
    });

    it('refuses an answer for a plus-one who was removed', function (): void {
        cpSignIn();
        $this->post($this->url, cpBody($this->anna))->assertStatus(303);
        $plusOne = cpPlusOne($this->anna);
        $this->post($this->url, cpBody($this->anna, coming: false))->assertStatus(303);

        $this->post($this->url, ['answers' => [['personId' => $plusOne->id, 'eventId' => $this->ceremony->id, 'attending' => true]]])->assertStatus(302)->assertSessionHasErrors('answers');

        expect(cpInA(fn () => Attendance::query()->where('person_id', $plusOne->id)->count()))->toBe(0);
    });
});

describe('refusals', function (): void {
    it('refuses a person without allowance, with no oracle between the reasons', function (): void {
        cpSignIn();

        $this->post($this->url, cpBody($this->ben))->assertStatus(302)->assertSessionHasErrors(cpRefusal($this->ben, 'refused'));

        expect(cpInA(fn () => Person::query()->count()))->toBe(3);
    });

    it('refuses a person who is a plus-one, even with a forced allowance (no chain)', function (): void {
        cpSignIn();
        $this->post($this->url, cpBody($this->anna))->assertStatus(303);
        $plusOne = cpPlusOne($this->anna);
        cpInA(function () use ($plusOne): void {
            $plusOne->plus_one_allowed = true;
            $plusOne->save();
        });

        $this->post($this->url, cpBody($plusOne, 'Jean'))->assertStatus(302)->assertSessionHasErrors(cpRefusal($plusOne, 'refused'));

        expect(cpInA(fn () => Person::query()->count()))->toBe(4);
    });

    it('refuses a person of another household or of another wedding, same answer as an unknown one', function (): void {
        $otherWedding = $this->ab->inB(fn () => Person::factory()->create(['plus_one_allowed' => true]));
        cpSignIn();

        $this->post($this->url, cpBody($this->stranger))->assertStatus(302)->assertSessionHasErrors(cpRefusal($this->stranger, 'refused'));
        $this->post($this->url, cpBody($otherWedding))->assertStatus(302)->assertSessionHasErrors(cpRefusal($otherWedding, 'refused'));
        $unknown = (string) Str::uuid();
        $this->post($this->url, ['answers' => cpBody($this->anna)['answers'], 'companions' => [['personId' => $unknown, 'coming' => true, 'firstName' => 'Paul']]])->assertStatus(302)->assertSessionHasErrors(cpRefusal($unknown, 'refused'));

        expect(cpInA(fn () => Person::query()->count()))->toBe(3)
            ->and($this->ab->inB(fn () => Person::query()->count()))->toBe(1);
    });

    it('takes the household from the session, never from the request', function (): void {
        cpSignIn();

        $this->post($this->url, [...cpBody($this->stranger), 'householdId' => $this->stranger->household_id, 'household_id' => $this->stranger->household_id, 'plus_one_of' => $this->stranger->id])->assertStatus(302);
        $this->post($this->url, [...cpBody($this->anna), 'householdId' => $this->stranger->household_id, 'household_id' => $this->stranger->household_id, 'plus_one_of' => $this->stranger->id, 'wedding_id' => 'x'])->assertStatus(303);

        expect(cpPlusOne($this->stranger))->toBeNull()
            ->and(cpPlusOne($this->anna)->household_id)->toBe($this->household->id);
    });

    it('answers 403 without a household session, and writes nothing', function (): void {
        $this->post($this->url, cpBody($this->anna))->assertStatus(403);

        expect(cpPlusOne($this->anna))->toBeNull();
    });

    it('refuses after the deadline, for adding, renaming and removing', function (): void {
        cpSignIn();
        $this->post($this->url, cpBody($this->anna))->assertStatus(303);
        cpInA(fn () => app(SetRsvpDeadline::class)(now()->subDay()->format('Y-m-d')));

        $this->post($this->url, cpBody($this->anna, 'Pierre'))->assertStatus(302)->assertSessionHasErrors('answers');
        $this->post($this->url, cpBody($this->anna, coming: false))->assertStatus(302)->assertSessionHasErrors('answers');

        expect(cpPlusOne($this->anna)->first_name)->toBe('Paul');
    });

    it('refuses when the household is full, then accepts once there is room', function (): void {
        config(['guests.max_household_members' => 2]);
        cpSignIn();

        $this->post($this->url, cpBody($this->anna))->assertStatus(302)->assertSessionHasErrors(cpRefusal($this->anna, 'full'));

        config(['guests.max_household_members' => 3]);
        $this->post($this->url, cpBody($this->anna))->assertStatus(303);
    });

    it('refuses when the wedding reached its limit of people', function (): void {
        config(['guests.max_people' => 3]);
        cpSignIn();

        $this->post($this->url, cpBody($this->anna))->assertStatus(302)->assertSessionHasErrors(cpRefusal($this->anna, 'full'));

        expect(cpPlusOne($this->anna))->toBeNull();
    });

    it('keeps the allowance revoked from letting the plus-one in', function (): void {
        cpSignIn();
        cpInA(function (): void {
            $this->anna->plus_one_allowed = false;
            $this->anna->save();
        });

        $this->post($this->url, cpBody($this->anna))->assertStatus(302)->assertSessionHasErrors(cpRefusal($this->anna, 'refused'));
    });
});
