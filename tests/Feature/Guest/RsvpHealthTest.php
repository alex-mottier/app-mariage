<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Internal\Consent;
use App\Domains\Compliance\Public\Actions\PublishConsentText;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Internal\PersonHealth;
use App\Domains\Guests\Internal\RsvpSubmission;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Domains\Guests\Public\Actions\RecordPersonHealth;
use App\Domains\Guests\Public\Actions\SetRsvpDeadline;
use App\Domains\Guests\Public\Data\PersonHealthInput;
use App\Models\User;
use App\Support\Health\ForbiddenFields;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 34b2 (S12, m387, m378, m88, m136) : les allergies dans le flux de réponse du foyer, et rien d'elles ailleurs que dans
 * `person_health` : ni `rsvp_submissions`, ni la session, ni les props, ni les logs. Qui saisit vient du serveur, jamais du corps.
 */

const RH_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';
const RH_SECRET = 'Arachides et pénicilline';

/** @return array<string, mixed> */
function rhEntry(Person $person, ?string $allergies = RH_SECRET, bool $consent = true, bool $onBehalf = false, array $extra = []): array
{
    return [...[
        'personId' => $person->id,
        'allergies' => $allergies,
        'consent' => $consent,
        'consentTextId' => test()->texts['allergies']->id,
        'onBehalfConsent' => $onBehalf,
        'onBehalfTextId' => test()->texts['onBehalf']->id,
    ], ...$extra];
}

function rhPublish(): void
{
    test()->texts = [
        'allergies' => app(PublishConsentText::class)('health_allergies', 'Texte allergies v1'),
        'onBehalf' => app(PublishConsentText::class)('health_on_behalf', 'Texte pour le compte de v1'),
    ];
}

function rhInA(Closure $callback): mixed
{
    return test()->ab->inA($callback);
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();
    // Texte non publié par défaut (la garde 34a le refuse) ; `rhPublish()` les publie pour les groupes qui en ont besoin.
    $this->texts = ['allergies' => (object) ['id' => (string) Str::uuid()], 'onBehalf' => (object) ['id' => (string) Str::uuid()]];
    $this->dinner = Event::factory()->create(['name' => 'Repas', 'starts_at' => '2027-06-12 19:00']);

    $this->household = Household::factory()->create(['name' => 'Famille Martin']);
    $adults = collect([
        Person::factory()->create(['first_name' => 'Anna', 'household_id' => $this->household->id]),
        Person::factory()->create(['first_name' => 'Ben', 'household_id' => $this->household->id]),
    ])->sortBy('id')->values();
    $this->referent = $adults[0];
    $this->member = $adults[1];
    $this->leo = Person::factory()->child()->create(['first_name' => 'Léo', 'household_id' => $this->household->id]);
    $this->stranger = Person::factory()->create(['household_id' => Household::factory()->create(['name' => 'Famille Autre'])->id]);

    $family = Group::factory()->create(['name' => 'Famille']);
    $family->people()->attach([$this->referent->id, $this->member->id, $this->leo->id]);
    app(InviteGroupToEvent::class)($this->dinner->id, $family->id);

    app(IssueInvitationLink::class)(User::factory()->create(), $this->household->id);
    $token = basename((string) parse_url((string) app(RevealInvitationLink::class)($this->household->id), PHP_URL_PATH));
    $host = 'https://'.$this->ab->a->slug.'.'.config('hosts.guest_domain');
    $this->entry = $host.'/i/'.$token;
    $this->url = $host.'/repondre';
    $this->ab->actAsA();

    $this->get($this->entry, ['User-Agent' => RH_SAFARI])->assertStatus(303);
});

describe('flow', function (): void {
    beforeEach(fn () => rhPublish());

    it('stores the allergies through the action, never in rsvp_submissions nor in the session (m136)', function (): void {
        $this->post($this->url, [
            'answers' => [['personId' => $this->member->id, 'eventId' => $this->dinner->id, 'attending' => true]],
            'health' => [rhEntry($this->member, onBehalf: true)],
        ])->assertStatus(303);

        expect(rhInA(fn () => PersonHealth::query()->where('person_id', $this->member->id)->sole()->allergies))->toBe(RH_SECRET)
            ->and(rhInA(fn () => RsvpSubmission::query()->count()))->toBe(1)
            ->and(DB::table('rsvp_submissions')->get()->toJson())->not->toContain('Arachides')
            ->and(json_encode(session()->all()))->not->toContain('Arachides');
    });

    it('takes who enters from the server, never from the body (m387)', function (): void {
        // Forged enteredBy: another member, and the person herself to dodge the on-behalf consent.
        $this->post($this->url, ['health' => [rhEntry($this->member, onBehalf: true, extra: ['enteredBy' => $this->leo->id, 'householdId' => $this->stranger->household_id])]])->assertStatus(303);

        $filler = rhInA(fn () => Consent::query()->where('consent_text_id', $this->texts['onBehalf']->id)->sole()->person_id);

        expect($filler)->toBe($this->referent->id);

        $this->post($this->url, ['health' => [rhEntry($this->leo, onBehalf: false, extra: ['enteredBy' => $this->leo->id])]])
            ->assertSessionHasErrors(['health.'.$this->leo->id => 'health_on_behalf']);

        expect(rhInA(fn () => PersonHealth::query()->where('person_id', $this->leo->id)->exists()))->toBeFalse();
    });

    it('refuses a child allergy when the household has no adult referent, and writes nothing (A1)', function (): void {
        // Organizer mistake: every adult marked as a child. No referent: a child must never be recorded as entering for himself.
        DB::table('people')->where('household_id', $this->household->id)->update(['kind' => PersonKind::Child->value]);

        $this->post($this->url, ['health' => [rhEntry($this->leo, onBehalf: true)]])
            ->assertSessionHasErrors(['health.'.$this->leo->id => 'health_on_behalf']);

        expect(rhInA(fn () => PersonHealth::query()->count()))->toBe(0)
            ->and(rhInA(fn () => Consent::query()->count()))->toBe(0);
    });

    it('needs no on-behalf consent when the referent enters his or her own allergies', function (): void {
        $this->post($this->url, ['health' => [rhEntry($this->referent, onBehalf: false)]])->assertStatus(303);

        expect(rhInA(fn () => Consent::query()->where('consent_text_id', $this->texts['onBehalf']->id)->count()))->toBe(0)
            ->and(rhInA(fn () => PersonHealth::query()->where('person_id', $this->referent->id)->exists()))->toBeTrue();
    });

    it('refuses a missing consent with the reason on the person and writes nothing, answers included', function (): void {
        $this->post($this->url, [
            'answers' => [['personId' => $this->referent->id, 'eventId' => $this->dinner->id, 'attending' => true]],
            'health' => [rhEntry($this->referent, consent: false)],
        ])->assertSessionHasErrors(['health.'.$this->referent->id => 'health_consent']);

        expect(rhInA(fn () => PersonHealth::query()->count()))->toBe(0)
            ->and(rhInA(fn () => RsvpSubmission::query()->count()))->toBe(0);
    });

    it('refuses a stale text version with its reason (m379)', function (): void {
        app(PublishConsentText::class)('health_allergies', 'Texte allergies v2');

        $this->post($this->url, ['health' => [rhEntry($this->referent)]])
            ->assertSessionHasErrors(['health.'.$this->referent->id => 'health_stale']);
    });

    it('corrects and erases by person through the link, even after the deadline, and keeps the proof', function (): void {
        $this->post($this->url, ['health' => [rhEntry($this->referent)]])->assertStatus(303);
        $this->post($this->url, ['health' => [rhEntry($this->referent, 'Gluten')]])->assertStatus(303);

        expect(rhInA(fn () => PersonHealth::query()->where('person_id', $this->referent->id)->sole()->allergies))->toBe('Gluten');

        rhInA(fn () => app(SetRsvpDeadline::class)('2020-01-01'));

        $this->post($this->url, ['answers' => [['personId' => $this->referent->id, 'eventId' => $this->dinner->id, 'attending' => true]]])
            ->assertSessionHasErrors('answers');
        $this->post($this->url, ['health' => [['personId' => $this->referent->id, 'allergies' => null]]])->assertStatus(303);

        expect(rhInA(fn () => PersonHealth::query()->where('person_id', $this->referent->id)->sole()->allergies))->toBeNull()
            ->and(rhInA(fn () => Consent::query()->where('consent_text_id', $this->texts['allergies']->id)->count()))->toBe(2);
    });

    it('requires the allergies key so that a missing field never erases', function (): void {
        $this->post($this->url, ['health' => [['personId' => $this->referent->id, 'consent' => true]]])->assertSessionHasErrors('health.0.allergies');
    });

    it('refuses a person of another household or wedding and leaves it intact (S5)', function (): void {
        $other = $this->ab->inB(fn () => Person::factory()->create());
        $this->ab->inB(fn () => app(RecordPersonHealth::class)($other->id, new PersonHealthInput(null)));

        foreach ([$this->stranger, $other] as $victim) {
            $this->post($this->url, ['health' => [rhEntry($victim)]])->assertSessionHasErrors(['health.'.$victim->id => 'health_refused']);
        }

        expect(rhInA(fn () => PersonHealth::query()->count()))->toBe(0)
            ->and($this->ab->inB(fn () => PersonHealth::query()->count()))->toBe(0);
    });
});

describe('exposure', function (): void {
    beforeEach(fn () => rhPublish());

    it('never flashes the health fields back into the session after an error (m136)', function (): void {
        $this->post($this->url, ['health' => [rhEntry($this->referent, consent: false)]])->assertSessionHasErrors();

        expect(json_encode(session()->all()))->not->toContain('Arachides')
            ->and(session()->getOldInput())->not->toHaveKeys(ForbiddenFields::BODY);
    });

    it('lists every health field of the body as forbidden for the error tracking', function (): void {
        $body = ['answers' => [1], 'health' => [rhEntry($this->referent)], 'allergies' => RH_SECRET, 'consent' => true, 'consentTextId' => 'x', 'onBehalfConsent' => true, 'onBehalfTextId' => 'y'];

        expect(array_keys(ForbiddenFields::redact($body)))->toBe(['answers'])
            ->and(ForbiddenFields::BODY)->toContain('health', 'allergies');
    });

    it('writes nothing of the body in the logs when the route fails', function (): void {
        $logged = [];
        Events::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = json_encode([$event->message, $event->context]);
        });
        PersonHealth::saving(static fn () => throw new RuntimeException('boom'));

        $this->post($this->url, ['health' => [rhEntry($this->referent)]])->assertStatus(500);

        expect($logged)->not->toBe([])
            ->and(implode("\n", $logged))->not->toContain('Arachides')->not->toContain('pénicilline');
    });

    it('returns only an already recorded flag, never the allergy, in props nor in the page (m88)', function (): void {
        $this->post($this->url, ['health' => [rhEntry($this->member, onBehalf: true)]])->assertStatus(303);

        $json = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])->get($this->url)->assertOk();
        $page = $json->json();
        $flags = collect($page['props']['form']['people'])->mapWithKeys(fn (array $person): array => [$person['id'] => $person['hasAllergies']])->all();

        expect($flags)->toBe([$this->referent->id => false, $this->member->id => true, $this->leo->id => false])
            ->and($json->getContent())->not->toContain('Arachides')->not->toContain('pénicilline')
            ->and($this->get($this->url)->assertOk()->getContent())->not->toContain('Arachides')->not->toContain('pénicilline')
            ->and($page['props']['form']['health']['enteredById'])->toBe($this->referent->id)
            ->and($page['props']['form']['health']['allergies']['id'])->toBe($this->texts['allergies']->id);
    });
});

describe('throttle (m378)', function (): void {
    it('limits the health writes of one household, so that repeated refusals do not flood the audit log', function (): void {
        config(['hosts.guest_health_rate_limit' => 2, 'hosts.guest_rsvp_rate_limit' => 100, 'hosts.guest_rsvp_household_rate_limit' => 100, 'hosts.guest_rate_limit' => 1000]);

        $before = rhInA(fn () => AuditEvent::query()->count());

        foreach ([1, 2] as $_) {
            $this->post($this->url, ['health' => [rhEntry($this->referent)]])->assertSessionHasErrors(['health.'.$this->referent->id => 'health_unavailable']);
        }

        $this->post($this->url, ['health' => [rhEntry($this->referent)]])->assertStatus(429);
        $this->post($this->url, ['health' => [rhEntry($this->referent)]])->assertStatus(429);

        expect(rhInA(fn () => AuditEvent::query()->count()) - $before)->toBe(2);
    });

    it('never echoes a health field in the 429 page (m163)', function (): void {
        config(['hosts.guest_health_rate_limit' => 1, 'hosts.guest_rsvp_rate_limit' => 100, 'hosts.guest_rsvp_household_rate_limit' => 100, 'hosts.guest_rate_limit' => 1000]);

        $this->post($this->url, ['health' => [rhEntry($this->referent)]]);

        $this->post($this->url, ['health' => [rhEntry($this->referent)]])->assertStatus(429)->assertDontSee(RH_SECRET)->assertDontSee('allergies');
    });

    it('does not count the sends without health', function (): void {
        config(['hosts.guest_health_rate_limit' => 1]);

        foreach ([1, 2, 3] as $_) {
            $this->post($this->url, ['answers' => [['personId' => $this->referent->id, 'eventId' => $this->dinner->id, 'attending' => true]]])->assertStatus(303);
        }
    });
});
