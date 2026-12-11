<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Guests\Internal\AccessLog;
use App\Domains\Guests\Internal\Attendance;
use App\Domains\Guests\Internal\RsvpSubmission;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Domains\Guests\Public\Actions\SetPersonEventException;
use App\Domains\Guests\Public\Actions\SetRsvpDeadline;
use App\Domains\Guests\Public\Data\AccessKind;
use App\Domains\Guests\Public\Data\AttendanceStatus;
use App\Domains\Guests\Public\Queries\ShowHouseholdRsvp;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 32a : réponses d'un foyer (S3, S5, S12, m85, m102). Le foyer vient de la session, jamais de la requête ; le serveur
 * refuse toute réponse hors des règles ; le journal des envois n'a jamais de santé.
 */

const RS_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';

function rsHost(Wedding $wedding): string
{
    return 'https://'.$wedding->slug.'.'.config('hosts.guest_domain');
}

/** @return list<array{personId: string, eventId: string, attending: bool}> */
function rsAnswer(Person $person, Event $event, bool $attending = true): array
{
    return [['personId' => $person->id, 'eventId' => $event->id, 'attending' => $attending]];
}

/** @return array<string, string> `personne|événement` => statut, dans le mariage courant */
function rsStatuses(): array
{
    return Attendance::query()->get()->mapWithKeys(fn (Attendance $row): array => [$row->person_id.'|'.$row->event_id => $row->status->value])->all();
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->a = $this->ab->a;
    $this->b = $this->ab->b;

    $this->ab->actAsA();
    $this->ceremony = Event::factory()->create(['name' => 'Cérémonie', 'starts_at' => '2027-06-12 15:00']);
    $this->dinner = Event::factory()->create(['name' => 'Repas', 'starts_at' => '2027-06-12 19:00']);
    $this->brunch = Event::factory()->create(['name' => 'Brunch', 'starts_at' => '2027-06-13 10:00', 'rsvp_enabled' => false]);
    $this->party = Event::factory()->create(['name' => 'Soirée des amis', 'starts_at' => '2027-06-11 20:00']);

    $this->household = Household::factory()->create(['name' => 'Famille Martin']);
    $this->anna = Person::factory()->create(['first_name' => 'Anna', 'household_id' => $this->household->id]);
    $this->ben = Person::factory()->create(['first_name' => 'Ben', 'household_id' => $this->household->id]);
    $this->leo = Person::factory()->child()->create(['first_name' => 'Léo', 'household_id' => $this->household->id]);
    $this->other = Person::factory()->create(['first_name' => 'Zoé', 'household_id' => Household::factory()->create(['name' => 'Famille Autre'])->id]);

    $this->family = Group::factory()->create(['name' => 'Famille']);
    $this->family->people()->attach([$this->anna->id, $this->ben->id, $this->leo->id]);
    $this->friends = Group::factory()->create(['name' => 'Amis']);
    $this->friends->people()->attach([$this->other->id]);

    foreach ([$this->ceremony, $this->dinner, $this->brunch] as $event) {
        app(InviteGroupToEvent::class)($event->id, $this->family->id);
    }
    app(InviteGroupToEvent::class)($this->party->id, $this->friends->id);

    app(IssueInvitationLink::class)(User::factory()->create(), $this->household->id);
    $token = basename((string) parse_url((string) app(RevealInvitationLink::class)($this->household->id), PHP_URL_PATH));
    $this->entry = rsHost($this->a).'/i/'.$token;
    $this->url = rsHost($this->a).'/repondre';
    $this->ab->actAsA();
});

/** Ouvre la session du foyer par son lien, comme un invité. */
function rsSignIn(): void
{
    test()->get(test()->entry, ['User-Agent' => RS_SAFARI])->assertStatus(303);
}

function rsInA(Closure $callback): mixed
{
    return test()->ab->inA($callback);
}

describe('submit', function (): void {
    it('stores one answer per person and per event, for the household of the session', function (): void {
        rsSignIn();

        $this->post($this->url, ['answers' => [
            ...rsAnswer($this->anna, $this->ceremony),
            ...rsAnswer($this->anna, $this->dinner, false),
            ...rsAnswer($this->leo, $this->ceremony),
        ]])->assertStatus(303)->assertRedirect($this->url);

        expect(rsInA(fn () => rsStatuses()))->toBe([
            $this->anna->id.'|'.$this->ceremony->id => 'yes',
            $this->anna->id.'|'.$this->dinner->id => 'no',
            $this->leo->id.'|'.$this->ceremony->id => 'yes',
        ]);
        expect(rsInA(fn () => Attendance::query()->pluck('answered_by_household_id')->unique()->all()))->toBe([$this->household->id]);
    });

    it('notes the answer in the access log of the household (28b)', function (): void {
        rsSignIn();
        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->ceremony)])->assertStatus(303);

        expect(rsInA(fn () => AccessLog::query()->where('household_id', $this->household->id)->pluck('kind')->map(fn ($kind) => $kind->value)->all()))
            ->toContain(AccessKind::Answered->value);
    });

    it('lets the household change its answers with the same link, one more line per sending', function (): void {
        rsSignIn();
        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->ceremony, true)])->assertStatus(303);
        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->ceremony, false)])->assertStatus(303);

        expect(rsInA(fn () => rsStatuses()))->toBe([$this->anna->id.'|'.$this->ceremony->id => 'no'])
            ->and(rsInA(fn () => RsvpSubmission::query()->count()))->toBe(2);
    });

    it('takes the household from the session, never from the request', function (): void {
        $stranger = rsInA(fn () => Household::factory()->create(['name' => 'Famille Autre 2']));
        rsSignIn();

        $this->post($this->url, ['household_id' => $stranger->id, 'householdId' => $stranger->id, 'answers' => rsAnswer($this->anna, $this->ceremony)])->assertStatus(303);

        expect(rsInA(fn () => Attendance::query()->pluck('answered_by_household_id')->all()))->toBe([$this->household->id])
            ->and(rsInA(fn () => RsvpSubmission::query()->pluck('household_id')->all()))->toBe([$this->household->id]);
    });

    it('refuses an anonymous visitor and writes nothing', function (): void {
        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->ceremony)])->assertForbidden();

        expect(rsInA(fn () => Attendance::query()->count() + RsvpSubmission::query()->count()))->toBe(0);
    });

    it('validates the shape of the body', function (array $body): void {
        rsSignIn();

        $this->post($this->url, $body)->assertSessionHasErrors();

        expect(rsInA(fn () => Attendance::query()->count()))->toBe(0);
    })->with([
        'no answers' => [[]],
        'empty list' => [['answers' => []]],
        'not a uuid' => [['answers' => [['personId' => 'x', 'eventId' => 'y', 'attending' => true]]]],
        'no status' => [['answers' => [['personId' => '0198a2f4-0000-7000-8000-000000000001', 'eventId' => '0198a2f4-0000-7000-8000-000000000002']]]],
    ]);
});

describe('server refusals (m85, m102)', function (): void {
    it('refuses an event reserved to another group, and writes nothing, not even the valid answers sent with it', function (): void {
        rsSignIn();

        $this->post($this->url, ['answers' => [...rsAnswer($this->anna, $this->ceremony), ...rsAnswer($this->anna, $this->party)]])
            ->assertSessionHasErrors(['answers' => 'refused']);

        expect(rsInA(fn () => Attendance::query()->count() + RsvpSubmission::query()->count()))->toBe(0);
    });

    it('refuses a person of another household of the same wedding', function (): void {
        rsSignIn();

        $this->post($this->url, ['answers' => rsAnswer($this->other, $this->party)])->assertSessionHasErrors(['answers' => 'refused']);

        expect(rsInA(fn () => Attendance::query()->count()))->toBe(0);
    });

    it('refuses an event the person was removed from by an exception', function (): void {
        rsInA(fn () => app(SetPersonEventException::class)($this->dinner->id, $this->leo->id, false));
        rsSignIn();

        $this->post($this->url, ['answers' => rsAnswer($this->leo, $this->dinner)])->assertSessionHasErrors(['answers' => 'refused']);
        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->dinner)])->assertStatus(303);
    });

    it('refuses an event closed to answers (rsvp_enabled false)', function (): void {
        rsSignIn();

        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->brunch)])->assertSessionHasErrors(['answers' => 'refused']);

        expect(rsInA(fn () => Attendance::query()->count()))->toBe(0);
    });

    it('refuses a deleted event', function (): void {
        rsSignIn();
        rsInA(fn () => $this->dinner->delete());

        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->dinner)])->assertSessionHasErrors(['answers' => 'refused']);

        expect(rsInA(fn () => Attendance::query()->count()))->toBe(0);
    });

    it('refuses the same person and event sent twice', function (): void {
        rsSignIn();

        $this->post($this->url, ['answers' => [...rsAnswer($this->anna, $this->ceremony), ...rsAnswer($this->anna, $this->ceremony, false)]])
            ->assertSessionHasErrors(['answers' => 'refused']);
    });

    it('refuses an event or a person of B sent from the session of A, B stays intact (S5)', function (): void {
        [, $victim] = $this->ab->seed(function (string $label): Attendance {
            $event = Event::factory()->create(['name' => $label]);
            $household = Household::factory()->create(['name' => $label]);
            $person = Person::factory()->create(['first_name' => $label, 'household_id' => $household->id]);

            $attendance = new Attendance;
            $attendance->event_id = $event->id;
            $attendance->person_id = $person->id;
            $attendance->answered_by_household_id = $household->id;
            $attendance->status = AttendanceStatus::Yes;
            $attendance->save();

            return $attendance;
        });
        rsSignIn();

        $this->ab->attackOverHttp(fn () => $this->post($this->url, ['answers' => [
            ['personId' => $victim->person_id, 'eventId' => $victim->event_id, 'attending' => false],
            ['personId' => $this->anna->id, 'eventId' => $victim->event_id, 'attending' => false],
        ]]), 302);

        expect($this->ab->inA(fn () => Attendance::query()->count()))->toBe(1);
    });
});

describe('deadline', function (): void {
    it('accepts answers and changes up to the last day included, refuses after, and keeps the answers', function (): void {
        rsInA(fn () => app(SetRsvpDeadline::class)('2027-05-01'));
        rsSignIn();

        $this->travelTo('2027-05-01 21:30:00');
        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->ceremony, true)])->assertStatus(303);

        $this->travelTo('2027-05-01 22:30:00');
        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->ceremony, false)])->assertSessionHasErrors(['answers' => 'closed']);

        expect(rsInA(fn () => rsStatuses()))->toBe([$this->anna->id.'|'.$this->ceremony->id => 'yes'])
            ->and(rsInA(fn () => RsvpSubmission::query()->count()))->toBe(1);
    });

    it('has no limit without a date, and rejects a malformed date', function (): void {
        rsSignIn();
        $this->travelTo('2031-01-01 12:00:00');

        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->ceremony)])->assertStatus(303);
        expect(fn () => rsInA(fn () => app(SetRsvpDeadline::class)('13/06/2027')))->toThrow(InvalidArgumentException::class);
        expect(fn () => rsInA(fn () => app(SetRsvpDeadline::class)('2027-02-30')))->toThrow(InvalidArgumentException::class);
    });
});

describe('read props', function (): void {
    it('lists, per person, the events open to answers, with the current status, for the household of the session only', function (): void {
        rsSignIn();
        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->dinner, false)])->assertStatus(303);

        $form = rsInA(fn () => app(ShowHouseholdRsvp::class)($this->household->id))->toArray();

        expect(array_column($form['events'], 'id'))->toBe([$this->ceremony->id, $this->dinner->id])
            ->and(array_column($form['people'], 'firstName'))->toBe(['Anna', 'Ben', 'Léo'])
            ->and($form['people'][2]['isChild'])->toBeTrue()
            ->and($form['open'])->toBeTrue()
            ->and($form['people'][0]['answers'])->toBe([
                ['eventId' => $this->ceremony->id, 'status' => null],
                ['eventId' => $this->dinner->id, 'status' => 'no'],
            ])
            ->and(json_encode($form))->not->toContain($this->party->id)->not->toContain($this->brunch->id)->not->toContain($this->other->id);
    });

    it('is closed after the deadline and null for a household of B', function (): void {
        rsInA(fn () => app(SetRsvpDeadline::class)('2027-05-01'));
        $this->travelTo('2027-05-03 12:00:00');

        expect(rsInA(fn () => app(ShowHouseholdRsvp::class)($this->household->id))->open)->toBeFalse()
            ->and(rsInA(fn () => app(ShowHouseholdRsvp::class)($this->household->id))->deadline)->toBe('2027-05-01');

        $this->ab->assertBlocked(fn () => app(ShowHouseholdRsvp::class)($this->ab->inB(fn () => Household::factory()->create()->id)));
    });
});

describe('submission log (S12)', function (): void {
    it('keeps identifiers and statuses only, whatever the request carries', function (): void {
        rsSignIn();

        $this->post($this->url, [
            'allergies' => 'arachides',
            'diet' => 'vegan',
            'answers' => [['personId' => $this->anna->id, 'eventId' => $this->ceremony->id, 'attending' => true, 'allergies' => 'gluten', 'note' => 'sans gluten']],
        ])->assertStatus(303);

        $row = rsInA(fn () => RsvpSubmission::query()->sole());
        $raw = (string) json_encode($row->getAttributes());

        expect($row->answers)->toBe([['person_id' => $this->anna->id, 'event_id' => $this->ceremony->id, 'status' => 'yes']])
            ->and($raw)->not->toContain('arachides')->not->toContain('gluten')->not->toContain('vegan');
        expect(Schema::getColumnListing('rsvp_submissions'))->toBe(['id', 'wedding_id', 'household_id', 'answers', 'created_at']);
        expect(Schema::getColumnListing('attendances'))->toBe(['id', 'wedding_id', 'event_id', 'person_id', 'answered_by_household_id', 'status', 'created_at', 'updated_at']);
    });

    it('is append-only: a line is neither updated nor deleted', function (): void {
        rsSignIn();
        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->ceremony)])->assertStatus(303);
        $row = rsInA(fn () => RsvpSubmission::query()->sole());

        expect(fn () => $this->ab->inA(fn () => $row->forceFill(['household_id' => $this->other->household_id])->save()))->toThrow(LogicException::class)
            ->and(fn () => $this->ab->inA(fn () => $row->delete()))->toThrow(LogicException::class)
            ->and(rsInA(fn () => RsvpSubmission::query()->count()))->toBe(1);
    });

    it('is append-only for mass writes too (A1)', function (): void {
        rsSignIn();
        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->ceremony)])->assertStatus(303);
        $before = rsInA(fn () => RsvpSubmission::query()->sole()->getAttributes());
        $row = ['id' => (string) Str::uuid7(), 'wedding_id' => $this->a->id, 'household_id' => $this->household->id, 'answers' => '[{"allergy":"arachides"}]', 'created_at' => now()];

        foreach ([
            fn () => RsvpSubmission::query()->update(['answers' => '[]']),
            fn () => RsvpSubmission::query()->insert($row),
            fn () => RsvpSubmission::query()->insert([$row]),
            fn () => RsvpSubmission::query()->insertGetId($row),
            fn () => RsvpSubmission::query()->insertOrIgnore([$row]),
            fn () => RsvpSubmission::query()->insertUsing(['id'], 'select 1'),
            fn () => RsvpSubmission::query()->upsert([$row], ['id']),
            fn () => RsvpSubmission::query()->updateOrInsert(['id' => $row['id']], $row),
            fn () => RsvpSubmission::query()->delete(),
            fn () => RsvpSubmission::query()->forceDelete(),
            fn () => RsvpSubmission::query()->where('household_id', $this->household->id)->delete(),
            fn () => RsvpSubmission::query()->truncate(),
            fn () => RsvpSubmission::query()->increment('id'),
            fn () => RsvpSubmission::query()->decrement('id'),
            fn () => RsvpSubmission::query()->incrementEach([], ['answers' => '[]']),
            fn () => RsvpSubmission::query()->decrementEach([], ['answers' => '[]']),
            fn () => RsvpSubmission::query()->touch(),
            fn () => RsvpSubmission::destroy($before['id']),
        ] as $attack) {
            expect(fn () => $this->ab->inA($attack))->toThrow(LogicException::class);
        }

        expect(rsInA(fn () => RsvpSubmission::query()->count()))->toBe(1)
            ->and(rsInA(fn () => RsvpSubmission::query()->sole()->getAttributes()))->toBe($before)
            ->and($this->ab->inB(fn () => RsvpSubmission::query()->count()))->toBe(0);
    });
});

describe('event deletion (m85)', function (): void {
    function rsDeleteUrl(Event $event): string
    {
        return 'https://'.config('hosts.app').'/w/alpha/events/'.$event->id;
    }

    it('logs event.deleted with the number of answers once some exist, and never the event name', function (): void {
        $this->withoutVite();
        rsSignIn();
        $this->post($this->url, ['answers' => [...rsAnswer($this->anna, $this->dinner), ...rsAnswer($this->ben, $this->dinner)]])->assertStatus(303);
        $user = rsInA(fn () => Membership::factory()->create()->user);

        $this->actingAs($user)->delete(rsDeleteUrl($this->dinner))->assertRedirect();

        $events = rsInA(fn () => AuditEvent::query()->where('action', AuditAction::EventDeleted->value)->get());

        expect($events)->toHaveCount(1)
            ->and($events->first()->meta)->toBe(['responses' => 2])
            ->and(json_encode($events->first()->getAttributes()))->not->toContain($this->dinner->name);
    });

    it('logs nothing for an event nobody answered', function (): void {
        $this->withoutVite();
        $user = rsInA(fn () => Membership::factory()->create()->user);

        $this->actingAs($user)->delete(rsDeleteUrl($this->party))->assertRedirect();

        expect(rsInA(fn () => AuditEvent::query()->where('action', AuditAction::EventDeleted->value)->count()))->toBe(0);
    });
});

/*
 * Tâche 32b : écran « Répondre » (S1, S3, S8, m94, m121, m122, m135).
 */
describe('screen (32b)', function (): void {
    /** @return array<string, mixed> */
    function rsScreen(string $url): array
    {
        return test()
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])
            ->get($url)
            ->assertOk()
            ->json();
    }

    it('shows the household its people and events, with the action paths given by the server', function (): void {
        rsSignIn();

        $page = rsScreen($this->url);

        expect($page['component'])->toBe('rsvp')
            ->and($page['props']['household']['firstNames'])->toBe(['Anna', 'Ben', 'Léo'])
            ->and(array_column($page['props']['form']['people'], 'firstName'))->toBe(['Anna', 'Ben', 'Léo'])
            ->and(array_column($page['props']['form']['events'], 'name'))->toBe(['Cérémonie', 'Repas'])
            ->and($page['props']['sent'])->toBeFalse()
            ->and($page['props']['routes'])->toBe(['submit' => '/repondre', 'companion' => '/repondre/accompagnant', 'forget' => '/non-merci', 'home' => '/'])
            ->and(json_encode($page['props']))->not->toContain('Zoé')->not->toContain('Soirée')->not->toContain('Brunch');
    });

    it('keeps the Open Graph tags generic on the answer screen (S1, m94)', function (): void {
        rsSignIn();

        preg_match_all('/<meta property="og:[^>]*>/', (string) $this->get($this->url)->assertOk()->getContent(), $matches);

        expect($matches[0])->not->toBeEmpty()
            ->and(implode('', $matches[0]))->not->toContain('Anna')->not->toContain('Martin');
    });

    it('encrypts the Inertia history of the guest site (m121)', function (): void {
        rsSignIn();

        expect(rsScreen($this->url)['encryptHistory'] ?? false)->toBeTrue();
    });

    it('clears the history when the household is forgotten (m121)', function (): void {
        rsSignIn();

        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])
            ->post(rsHost($this->a).'/non-merci')
            ->assertStatus(303);

        expect(rsScreen(rsHost($this->a))['clearHistory'] ?? false)->toBeTrue();
    });

    it('gives the home page the paths of its actions instead of hard-coded ones (m122)', function (): void {
        rsSignIn();

        $routes = rsScreen(rsHost($this->a))['props']['routes'];

        expect($routes)->toBe(['forget' => route('guest.household.forget', ['slug' => $this->a->slug], false), 'rsvp' => route('guest.rsvp', ['slug' => $this->a->slug], false)]);
    });

    it('tells the home page whether the household has answered yet', function (): void {
        rsSignIn();

        expect(rsScreen(rsHost($this->a))['props']['rsvp'])->toBe(['open' => true, 'answered' => false]);

        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->dinner)])->assertStatus(303);

        expect(rsScreen(rsHost($this->a))['props']['rsvp'])->toBe(['open' => true, 'answered' => true]);
    });

    it('sends a visitor without household back to the home page', function (): void {
        $this->get($this->url)->assertStatus(303)->assertRedirect(rsHost($this->a));
    });

    it('answers 404 on the other hosts and on a wedding it does not belong to', function (): void {
        rsSignIn();

        $this->get('https://'.config('hosts.app').'/repondre')->assertNotFound();
        $this->get(rsHost($this->b).'/repondre')->assertRedirect(rsHost($this->b));
    });

    it('shows the confirmation once after a send, with the saved answers', function (): void {
        rsSignIn();
        $this->post($this->url, ['answers' => rsAnswer($this->anna, $this->dinner, false)])->assertRedirect($this->url);

        $first = rsScreen($this->url);
        $second = rsScreen($this->url);

        expect($first['props']['sent'])->toBeTrue()
            ->and($first['props']['form']['people'][0]['answers'][1]['status'])->toBe('no')
            ->and($second['props']['sent'])->toBeFalse();
    });

    it('limits the sends of one household whatever the IP address (m135)', function (): void {
        config(['hosts.guest_rsvp_rate_limit' => 100, 'hosts.guest_rsvp_household_rate_limit' => 3, 'hosts.guest_rate_limit' => 1000]);
        rsSignIn();

        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->post($this->url, ['answers' => rsAnswer($this->anna, $this->dinner)])->assertStatus(303);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.4'])->post($this->url, ['answers' => rsAnswer($this->anna, $this->dinner)])->assertStatus(429);
        expect(rsInA(fn () => RsvpSubmission::query()->count()))->toBe(3);
    });
});
