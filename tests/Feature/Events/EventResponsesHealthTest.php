<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\Actions\PublishConsentText;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\PersonHealth;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Domains\Guests\Public\Actions\RecordPersonHealth;
use App\Domains\Guests\Public\Actions\RevealPeopleHealth;
use App\Domains\Guests\Public\Data\PersonHealthInput;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 35c (S12) : allergies sur l'écran des réponses, seulement avec `guests.health.view`. Lecture journalisée sans la valeur
 * (m389), valeur illisible = ligne « illisible » sans 500 (m119), historique Inertia chiffré sur le back-office (m220).
 */

function ehUrl(string $slug, string $eventId): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/events/'.$eventId.'/responses';
}

/** Crée un événement, un foyer et une personne invitée qui déclare `$allergies`, dans le mariage du contexte. */
function ehInvitedPerson(string $name, string $allergies): array
{
    $text = app(PublishConsentText::class)('health_allergies', 'Texte allergies '.$name);
    app(PublishConsentText::class)('health_on_behalf', 'Texte pour le compte de '.$name);
    $event = Event::factory()->create(['name' => 'Repas '.$name]);
    $household = Household::factory()->create(['name' => 'Foyer '.$name]);
    $person = Person::factory()->create(['first_name' => $name, 'last_name' => null, 'household_id' => $household->id]);
    $group = Group::factory()->create(['name' => 'Groupe '.$name]);
    $group->people()->attach($person->id);
    app(InviteGroupToEvent::class)($event->id, $group->id);
    app(RecordPersonHealth::class)($person->id, new PersonHealthInput($allergies, true, $text->id));

    return [$event, $person];
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    [$this->event, $this->anna] = ehInvitedPerson('Anna', 'Arachides');
});

describe('permission guests.health.view (S12)', function (): void {
    it('sends the allergies to a holder of guests.health.view and records the read', function (): void {
        Gate::define('guests.health.view', fn (): bool => true);

        $this->actingAs($this->user)->get(ehUrl('alpha', $this->event->id))->assertOk()
            ->assertInertia(fn ($page) => $page->has('health', 1)
                ->where('health.0.personId', $this->anna->id)
                ->where('health.0.allergies', 'Arachides')
                ->where('health.0.readable', true));

        $this->ab->actAsA();
        $event = AuditEvent::query()->where('action', AuditAction::PersonHealthRead)->sole();

        expect($event->actor_user_id)->toBe($this->user->id)
            ->and($event->meta)->toBe(['person_id' => $this->anna->id])
            ->and(json_encode(DB::table('audit_events')->get()))->not->toContain('Arachides');
    });

    it('leaves the health key out of the props, and the value out of the page, without the permission', function (): void {
        Gate::define('guests.health.view', fn (): bool => false);

        $response = $this->actingAs($this->user)->get(ehUrl('alpha', $this->event->id))->assertOk()
            ->assertInertia(fn ($page) => $page->missing('health')->has('responses.rows', 1));

        $this->ab->actAsA();
        expect($response->getContent())->not->toContain('Arachides')->not->toContain('"health"')
            ->and(AuditEvent::query()->where('action', AuditAction::PersonHealthRead)->count())->toBe(0);
    });

    it('does not decrypt anything without the permission', function (): void {
        Gate::define('guests.health.view', fn (): bool => false);
        // A value that cannot be decrypted would be logged if it were read.
        DB::table('person_health')->update(['allergies' => 'garbage']);
        Log::shouldReceive('warning')->never();

        $this->actingAs($this->user)->get(ehUrl('alpha', $this->event->id))->assertOk()->assertInertia(fn ($page) => $page->missing('health'));
    });

    it('decrypts and audits nothing on a partial reload of the history only', function (): void {
        Gate::define('guests.health.view', fn (): bool => true);
        $household = Person::query()->findOrFail($this->anna->id)->household_id;
        $url = ehUrl('alpha', $this->event->id).'?household='.$household;
        $version = (string) app(HandleInertiaRequests::class)->version(Request::create('/'));
        $this->ab->actAsA();
        $before = AuditEvent::query()->where('action', AuditAction::PersonHealthRead)->count();
        // An undecryptable value would be logged if it were read.
        DB::table('person_health')->update(['allergies' => 'garbage']);
        Log::shouldReceive('warning')->never();

        $this->actingAs($this->user)->get($url, [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'wedding/event-responses',
            'X-Inertia-Partial-Data' => 'history',
            'X-Inertia-Version' => $version,
        ])->assertOk()->assertJsonMissingPath('props.health')->assertJsonPath('props.history.householdName', 'Foyer Anna');

        $this->ab->actAsA();
        expect(AuditEvent::query()->where('action', AuditAction::PersonHealthRead)->count())->toBe($before);
    });

    it('records one read per displayed person on a full page', function (): void {
        Gate::define('guests.health.view', fn (): bool => true);

        $this->actingAs($this->user)->get(ehUrl('alpha', $this->event->id))->assertOk();

        $this->ab->actAsA();
        expect(AuditEvent::query()->where('action', AuditAction::PersonHealthRead)->count())->toBe(1);
    });

    it('sends nothing for a person who has no allergy recorded', function (): void {
        Gate::define('guests.health.view', fn (): bool => true);
        app(RecordPersonHealth::class)($this->anna->id, new PersonHealthInput(null));

        $this->actingAs($this->user)->get(ehUrl('alpha', $this->event->id))->assertOk()->assertInertia(fn ($page) => $page->has('health', 0));
        $this->ab->actAsA();
        expect(AuditEvent::query()->where('action', AuditAction::PersonHealthRead)->count())->toBe(0);
    });
});

describe('page protection (S8, S12)', function (): void {
    it('is private, never cached, and keeps its Inertia history encrypted (m220)', function (): void {
        Gate::define('guests.health.view', fn (): bool => true);

        $response = $this->actingAs($this->user)->get(ehUrl('alpha', $this->event->id))->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
            ->and($response->getContent())->toMatch('/encryptHistory\W{0,8}:\s*true/');
    });

    it('encrypts the history of every back-office route of a wedding, not only this page', function (): void {
        $content = $this->actingAs($this->user)->get('https://'.config('hosts.app').'/w/alpha/guests')->assertOk()->getContent();

        expect($content)->toMatch('/encryptHistory\W{0,8}:\s*true/');
    });

    it('writes nothing to the application log when every value is readable', function (): void {
        Gate::define('guests.health.view', fn (): bool => true);
        Log::shouldReceive('warning')->never();

        $this->actingAs($this->user)->get(ehUrl('alpha', $this->event->id))->assertOk();
    });
});

describe('unreadable value (m119)', function (): void {
    beforeEach(function (): void {
        [, $this->ben] = ehInvitedPerson('Ben', 'Gluten');
        DB::table('person_health')->where('person_id', $this->anna->id)->update(['allergies' => 'not-a-valid-payload']);
    });

    it('shows the broken row as unreadable and still lists the others, signalling it without the value', function (): void {
        Gate::define('guests.health.view', fn (): bool => true);
        Log::shouldReceive('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ['person_id' => $this->anna->id] && ! str_contains($message, 'not-a-valid-payload'));

        $health = app(RevealPeopleHealth::class)([$this->anna->id, $this->ben->id], $this->user);
        $byPerson = collect($health)->keyBy('personId');

        expect($health)->toHaveCount(2)
            ->and($byPerson[$this->anna->id]->readable)->toBeFalse()
            ->and($byPerson[$this->anna->id]->allergies)->toBeNull()
            ->and($byPerson[$this->ben->id]->allergies)->toBe('Gluten');
    });

    it('answers 200 on the page instead of 500', function (): void {
        Gate::define('guests.health.view', fn (): bool => true);
        Log::shouldReceive('warning')->once();

        $this->actingAs($this->user)->get(ehUrl('alpha', $this->event->id))->assertOk()
            ->assertInertia(fn ($page) => $page->has('health', 1)->where('health.0.readable', false)->where('health.0.allergies', null));
    });

    it('serializes the model without reading the value, even when it is unreadable', function (): void {
        $health = PersonHealth::query()->where('person_id', $this->anna->id)->sole();

        expect($health->toArray())->not->toHaveKey('allergies')
            ->and($health->toJson())->not->toContain('not-a-valid-payload')->not->toContain('allergies');
    });
});

describe('audit of organizer actions (m389)', function (): void {
    it('records a correction and an erasure with the person and the actor, never the value', function (): void {
        $text = app(PublishConsentText::class)('health_allergies', 'Texte v3');

        app(RecordPersonHealth::class)($this->anna->id, new PersonHealthInput('Noix', true, $text->id), $this->user);
        app(RecordPersonHealth::class)($this->anna->id, new PersonHealthInput(null), $this->user);

        $events = AuditEvent::query()->whereIn('action', [AuditAction::PersonHealthCorrected, AuditAction::PersonHealthCleared])->orderBy('created_at')->get();

        expect($events->pluck('action')->all())->toEqualCanonicalizing([AuditAction::PersonHealthCorrected, AuditAction::PersonHealthCleared])
            ->and($events->pluck('actor_user_id')->unique()->all())->toBe([$this->user->id])
            ->and($events->pluck('meta')->unique()->all())->toBe([['person_id' => $this->anna->id]])
            ->and(json_encode(DB::table('audit_events')->get()))->not->toContain('Noix');
    });

    it('records nothing for a guest filling their own answer (no actor)', function (): void {
        $text = app(PublishConsentText::class)('health_allergies', 'Texte v4');

        app(RecordPersonHealth::class)($this->anna->id, new PersonHealthInput('Noix', true, $text->id));

        expect(AuditEvent::query()->whereIn('action', [AuditAction::PersonHealthCorrected, AuditAction::PersonHealthCleared])->count())->toBe(0);
    });
});

describe('isolation A/B (S5)', function (): void {
    it('returns nothing for a person of B and leaks no B value on the page', function (): void {
        Gate::define('guests.health.view', fn (): bool => true);
        [, $personB] = $this->ab->seed(fn (string $label): Person => ehInvitedPerson($label, $label)[1]);

        expect(app(RevealPeopleHealth::class)([$personB->id], $this->user))->toBe([]);

        $this->ab->attackOverHttp(fn () => $this->actingAs($this->user)->get(ehUrl('alpha', $this->event->id)));
    });
});
