<?php

declare(strict_types=1);

use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Internal\Consent;
use App\Domains\Compliance\Internal\ConsentText;
use App\Domains\Compliance\Public\Actions\PublishConsentText;
use App\Domains\Compliance\Public\Actions\RequirePublishedHealthConsentTexts;
use App\Domains\Compliance\Public\Actions\SyncConsentTexts;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Compliance\Public\Exceptions\ConsentTextUnpublished;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Support\Tenancy\UnscopedWeddingQuery;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 34a (S12, m367, m369) : la table `consents`, textes et consentements infalsifiables en base (déclencheurs), et la
 * garde « pas de santé sans texte publié ». Les déclencheurs sont éprouvés par des requêtes qui contournent le modèle.
 * Sous Postgres, une requête refusée abandonne la transaction du test : chaque tentative passe par un point de reprise.
 */

/** Le message de la base si `$write` est refusée, sinon un échec : chaque tentative est isolée par un point de reprise. */
function dbRefusal(Closure $write): string
{
    try {
        DB::transaction($write);
    } catch (QueryException $refused) {
        return $refused->getMessage();
    }

    return 'accepted';
}

function giveConsent(Person $person, ConsentText $text): Consent
{
    $consent = new Consent;
    $consent->forceFill(['person_id' => $person->id, 'consent_text_id' => $text->id, 'given_at' => now()])->save();

    return $consent;
}

function publishedText(string $purpose = 'health_allergies', string $body = 'Texte publié'): ConsentText
{
    $id = app(PublishConsentText::class)($purpose, $body)->id;

    return ConsentText::query()->findOrFail($id);
}

describe('isolation between weddings (S5)', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $text = publishedText();
        $this->ab->seed(function (string $label) use ($text): Consent {
            $household = Household::factory()->create(['name' => $label]);

            return giveConsent(Person::factory()->create(['household_id' => $household->id]), $text);
        });
    });

    it('lists only the consents of the current wedding', function (): void {
        $this->ab->attackFromA(fn () => Consent::query()->get());
        $this->ab->assertAggregateEquals(fn () => Consent::query()->count(), 1);
    });

    it('refuses to drop the wedding scope or to write into the other wedding', function (): void {
        $this->ab->assertBlocked(fn () => Consent::query()->withoutGlobalScopes()->get(), UnscopedWeddingQuery::class);
        $this->ab->assertBlocked(fn (TenantAB $ab) => $ab->victims()[0]->delete(), LogicException::class);
    });

    it('refuses a consent of wedding A that points at a person of wedding B', function (): void {
        $personB = $this->ab->inB(fn () => Person::query()->firstOrFail());
        $text = ConsentText::query()->firstOrFail();

        $refusal = dbRefusal(fn () => DB::table('consents')->insert([
            'id' => (string) Str::uuid7(),
            'wedding_id' => $this->ab->inA(fn () => Person::query()->firstOrFail())->wedding_id,
            'person_id' => $personB->id,
            'consent_text_id' => $text->id,
            'given_at' => now(),
        ]));

        expect($refusal)->not->toBe('accepted');
    });
});

describe('published texts are immutable in the database (m367)', function (): void {
    beforeEach(function (): void {
        $this->text = publishedText();
    });

    it('refuses a direct UPDATE that bypasses the model and the builder', function (): void {
        expect(dbRefusal(fn () => ConsentText::query()->toBase()->update(['body' => 'X'])))->toContain('consent_texts_immutable')
            ->and(dbRefusal(fn () => DB::table('consent_texts')->update(['body_hash' => 'X'])))->toContain('consent_texts_immutable')
            ->and(ConsentText::query()->firstOrFail()->body)->toBe('Texte publié');
    });

    it('refuses a direct DELETE', function (): void {
        expect(dbRefusal(fn () => DB::table('consent_texts')->delete()))->toContain('consent_texts_immutable')
            ->and(ConsentText::query()->count())->toBe(1);
    });

    it('still accepts a new version, and the sync command keeps working', function (): void {
        publishedText('health_allergies', 'Texte révisé');
        $this->artisan('compliance:sync-consent-texts')->assertSuccessful();
        app(SyncConsentTexts::class)();

        expect(ConsentText::query()->where('purpose', 'health_allergies')->max('version'))->toBeGreaterThanOrEqual(2);
    });
});

describe('consents are evidence (m367)', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
        $this->text = publishedText();
        $this->person = Person::factory()->create(['household_id' => Household::factory()->create()->id]);
        $this->consent = giveConsent($this->person, $this->text);
    });

    it('refuses to update a consent', function (): void {
        expect(dbRefusal(fn () => DB::table('consents')->update(['given_at' => now()->addYear()])))->toContain('consents_immutable')
            ->and(dbRefusal(fn () => DB::table('consents')->update(['consent_text_id' => publishedText('health_on_behalf', 'Autre')->id])))->toContain('consents_immutable');
    });

    it('refuses a direct DELETE while the person exists, even a soft-deleted one', function (): void {
        expect(dbRefusal(fn () => DB::table('consents')->delete()))->toContain('consents_immutable');

        $this->person->delete();

        expect(dbRefusal(fn () => DB::table('consents')->delete()))->toContain('consents_immutable')
            ->and(DB::table('consents')->count())->toBe(1);
    });

    it('is erased with its person: the BEFORE DELETE trigger sees the person already deleted by the cascade', function (): void {
        $other = giveConsent(Person::factory()->create(['household_id' => $this->person->household_id]), $this->text);

        $this->person->forceDelete();

        expect(DB::table('consents')->pluck('id')->all())->toBe([$other->id])
            ->and(ConsentText::query()->count())->toBe(1);
    });

    it('keeps a text that a consent refers to', function (): void {
        expect(dbRefusal(fn () => DB::table('consent_texts')->where('id', $this->text->id)->delete()))->not->toBe('accepted');
    });
});

describe('no health without a published text (m369)', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
    });

    it('refuses and logs when a purpose has no published version', function (string $published, string $missing): void {
        publishedText($published, 'Texte');

        expect(fn () => app(RequirePublishedHealthConsentTexts::class)())->toThrow(ConsentTextUnpublished::class);

        $event = AuditEvent::query()->firstOrFail();

        expect($event->action)->toBe(AuditAction::ConsentTextUnpublished)
            ->and($event->meta)->toBe(['purpose' => $missing]);
    })->with([
        'allergies only' => ['health_allergies', 'health_on_behalf'],
        'on behalf only' => ['health_on_behalf', 'health_allergies'],
    ]);

    it('refuses and logs when nothing is published', function (): void {
        expect(fn () => app(RequirePublishedHealthConsentTexts::class)())->toThrow(ConsentTextUnpublished::class)
            ->and(AuditEvent::query()->count())->toBe(1);
    });

    it('lets the write through once both texts are published, without logging', function (): void {
        publishedText('health_allergies', 'A');
        publishedText('health_on_behalf', 'B');

        app(RequirePublishedHealthConsentTexts::class)();

        expect(AuditEvent::query()->count())->toBe(0);
    });
});

describe('TRUNCATE (A1, Postgres only)', function (): void {
    beforeEach(function (): void {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row triggers miss TRUNCATE on PostgreSQL only (SQLite turns truncate() into DELETE).');
        }
    });

    it('refuses truncating consent_texts, with the query builder or the model', function (): void {
        publishedText();

        expect(dbRefusal(fn () => DB::table('consent_texts')->truncate()))->toContain('consent_texts_immutable')
            ->and(dbRefusal(fn () => ConsentText::query()->toBase()->truncate()))->toContain('consent_texts_immutable')
            ->and(ConsentText::query()->count())->toBe(1);
    });

    it('refuses truncating consents', function (): void {
        expect(dbRefusal(fn () => DB::table('consents')->truncate()))->toContain('consents_immutable');
    });
});
