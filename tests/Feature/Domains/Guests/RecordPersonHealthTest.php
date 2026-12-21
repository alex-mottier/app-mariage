<?php

declare(strict_types=1);

use App\Domains\Compliance\Internal\Consent;
use App\Domains\Compliance\Public\Actions\PublishConsentText;
use App\Domains\Compliance\Public\Exceptions\ConsentTextStale;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\PersonHealth;
use App\Domains\Guests\Public\Actions\RecordPersonHealth;
use App\Domains\Guests\Public\Data\PersonHealthInput;
use App\Domains\Guests\Public\Exceptions\PersonHealthRefused;
use App\Domains\Guests\Public\Queries\HasRecordedAllergies;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 34b1 (S12) : stockage chiffré des allergies et Action serveur. Consentement explicite et versionné, effacement
 * qui garde la preuve, suppression définitive de la personne (isolation A/B et garde 34a : fichiers voisins).
 */

function publishHealthTexts(): array
{
    return [
        'allergies' => app(PublishConsentText::class)('health_allergies', 'Texte allergies v1'),
        'onBehalf' => app(PublishConsentText::class)('health_on_behalf', 'Texte pour le compte de v1'),
    ];
}

function recordHealth(string $personId, PersonHealthInput $input): void
{
    app(RecordPersonHealth::class)($personId, $input);
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();
    $this->texts = publishHealthTexts();
    $household = Household::factory()->create();
    $this->person = Person::factory()->create(['household_id' => $household->id]);
    $this->sibling = Person::factory()->create(['household_id' => $household->id]);
    $this->stranger = Person::factory()->create(['household_id' => Household::factory()->create()->id]);
});

describe('recording and correcting', function (): void {
    it('stores the allergies encrypted and writes the consent with the displayed version', function (): void {
        recordHealth($this->person->id, new PersonHealthInput('Arachides', true, $this->texts['allergies']->id));

        $health = PersonHealth::query()->sole();
        $consent = Consent::query()->sole();

        expect($health->allergies)->toBe('Arachides')
            ->and($health->wedding_id)->toBe($this->ab->a->id)
            ->and(DB::table('person_health')->value('allergies'))->not->toContain('Arachides')
            ->and($consent->person_id)->toBe($this->person->id)
            ->and($consent->consent_text_id)->toBe($this->texts['allergies']->id)
            ->and($health->toArray())->not->toHaveKey('allergies')
            ->and(app(HasRecordedAllergies::class)($this->person->id))->toBeTrue();
    });

    it('corrects the value in place and records a new proof', function (): void {
        recordHealth($this->person->id, new PersonHealthInput('Arachides', true, $this->texts['allergies']->id));
        recordHealth($this->person->id, new PersonHealthInput('Lait', true, $this->texts['allergies']->id));

        expect(PersonHealth::query()->count())->toBe(1)
            ->and(PersonHealth::query()->sole()->allergies)->toBe('Lait')
            ->and(Consent::query()->count())->toBe(2);
    });

    it('records the on-behalf consent of the household member who types', function (): void {
        recordHealth($this->person->id, new PersonHealthInput('Gluten', true, $this->texts['allergies']->id, $this->sibling->id, true, $this->texts['onBehalf']->id));

        $consents = Consent::query()->get()->keyBy('person_id');

        expect($consents)->toHaveCount(2)
            ->and($consents[$this->person->id]->consent_text_id)->toBe($this->texts['allergies']->id)
            ->and($consents[$this->sibling->id]->consent_text_id)->toBe($this->texts['onBehalf']->id);
    });

    it('needs no on-behalf consent when the person types for themselves', function (): void {
        recordHealth($this->person->id, new PersonHealthInput('Gluten', true, $this->texts['allergies']->id, $this->person->id));

        expect(Consent::query()->count())->toBe(1);
    });
});

describe('no consent, nothing written', function (): void {
    it('refuses a missing or false consent', function (PersonHealthInput $input): void {
        expect(fn () => recordHealth($this->person->id, $input))->toThrow(PersonHealthRefused::class)
            ->and(PersonHealth::query()->count())->toBe(0)
            ->and(Consent::query()->count())->toBe(0);
    })->with([
        'unchecked' => fn () => new PersonHealthInput('Arachides', false, 'x'),
        'no version' => fn () => new PersonHealthInput('Arachides', true, null),
    ]);

    it('refuses an entry for another member without the on-behalf consent', function (): void {
        $input = new PersonHealthInput('Gluten', true, $this->texts['allergies']->id, $this->sibling->id, false, $this->texts['onBehalf']->id);

        expect(fn () => recordHealth($this->person->id, $input))->toThrow(PersonHealthRefused::class)
            ->and(PersonHealth::query()->count())->toBe(0)
            ->and(Consent::query()->count())->toBe(0);
    });

    it('refuses an entry on behalf of someone outside the household', function (): void {
        $input = new PersonHealthInput('Gluten', true, $this->texts['allergies']->id, $this->stranger->id, true, $this->texts['onBehalf']->id);

        expect(fn () => recordHealth($this->person->id, $input))->toThrow(PersonHealthRefused::class)
            ->and(PersonHealth::query()->count())->toBe(0)
            ->and(Consent::query()->count())->toBe(0);
    });

    it('refuses an oversized value', function (): void {
        expect(fn () => recordHealth($this->person->id, new PersonHealthInput(str_repeat('a', 2001), true, $this->texts['allergies']->id)))
            ->toThrow(PersonHealthRefused::class);
    });
});

describe('stale versions are refused (m379)', function (): void {
    it('refuses a text version that is no longer current and writes nothing', function (): void {
        $old = $this->texts['allergies']->id;
        app(PublishConsentText::class)('health_allergies', 'Texte allergies v2');

        expect(fn () => recordHealth($this->person->id, new PersonHealthInput('Arachides', true, $old)))->toThrow(ConsentTextStale::class)
            ->and(PersonHealth::query()->count())->toBe(0)
            ->and(Consent::query()->count())->toBe(0);
    });

    it('refuses a stale on-behalf version without keeping the first consent', function (): void {
        $old = $this->texts['onBehalf']->id;
        app(PublishConsentText::class)('health_on_behalf', 'Texte pour le compte de v2');
        $input = new PersonHealthInput('Gluten', true, $this->texts['allergies']->id, $this->sibling->id, true, $old);

        expect(fn () => recordHealth($this->person->id, $input))->toThrow(ConsentTextStale::class)
            ->and(PersonHealth::query()->count())->toBe(0)
            ->and(Consent::query()->count())->toBe(0);
    });

    it('refuses the version of another purpose or an unknown one', function (string $which): void {
        $id = $which === 'other' ? $this->texts['onBehalf']->id : (string) Str::uuid7();

        expect(fn () => recordHealth($this->person->id, new PersonHealthInput('Arachides', true, $id)))->toThrow(ConsentTextStale::class);
    })->with(['other', 'unknown']);
});

describe('erasing', function (): void {
    it('empties the value, keeps the row and keeps the consent as proof', function (): void {
        recordHealth($this->person->id, new PersonHealthInput('Arachides', true, $this->texts['allergies']->id));
        recordHealth($this->person->id, new PersonHealthInput(null));

        expect(PersonHealth::query()->sole()->allergies)->toBeNull()
            ->and(DB::table('person_health')->value('allergies'))->toBeNull()
            ->and(Consent::query()->count())->toBe(1)
            ->and(app(HasRecordedAllergies::class)($this->person->id))->toBeFalse();
    });

    it('treats a blank value as an erasure and needs no consent', function (): void {
        recordHealth($this->person->id, new PersonHealthInput('Arachides', true, $this->texts['allergies']->id));
        recordHealth($this->person->id, new PersonHealthInput('   '));

        expect(PersonHealth::query()->sole()->allergies)->toBeNull();
    });

    it('does nothing for a person without a record', function (): void {
        recordHealth($this->person->id, new PersonHealthInput(null));

        expect(PersonHealth::query()->count())->toBe(0)->and(Consent::query()->count())->toBe(0);
    });
});

describe('permanent deletion of the person', function (): void {
    it('takes the health and the consents with it', function (): void {
        recordHealth($this->person->id, new PersonHealthInput('Arachides', true, $this->texts['allergies']->id));
        recordHealth($this->sibling->id, new PersonHealthInput('Lait', true, $this->texts['allergies']->id));

        $this->person->forceDelete();

        expect(DB::table('person_health')->pluck('person_id')->all())->toBe([$this->sibling->id])
            ->and(DB::table('consents')->pluck('person_id')->all())->toBe([$this->sibling->id]);
    });
});

describe('key rotation (S13)', function (): void {
    it('rewrites the allergies encrypted with a previous key, across weddings', function (): void {
        recordHealth($this->person->id, new PersonHealthInput('Arachides', true, $this->texts['allergies']->id));
        $before = DB::table('person_health')->value('allergies');

        config(['health.previous_keys' => [config('health.key')], 'health.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);

        expect(Artisan::call('health:reencrypt'))->toBe(0)
            ->and(DB::table('person_health')->value('allergies'))->not->toBe($before)
            ->and(PersonHealth::query()->sole()->allergies)->toBe('Arachides');
    });
});
