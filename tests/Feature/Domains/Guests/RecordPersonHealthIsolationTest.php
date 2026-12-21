<?php

declare(strict_types=1);

use App\Domains\Compliance\Internal\Consent;
use App\Domains\Compliance\Public\Actions\PublishConsentText;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\PersonHealth;
use App\Domains\Guests\Public\Actions\RecordPersonHealth;
use App\Domains\Guests\Public\Data\PersonHealthInput;
use App\Domains\Guests\Public\Queries\HasRecordedAllergies;
use App\Support\Tenancy\UnscopedWeddingQuery;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 34b1 (S5, S12) : la santé d'un mariage reste dans son mariage. A tente de lire, d'écrire et d'interroger B.
 */

beforeEach(function (): void {
    $this->allergies = app(PublishConsentText::class)('health_allergies', 'Texte allergies v1');
    $this->onBehalf = app(PublishConsentText::class)('health_on_behalf', 'Texte pour le compte de v1');
    $this->ab = TenantAB::fresh();
    [$this->personA, $this->personB] = $this->ab->seed(fn (string $label): Person => Person::factory()->create(['household_id' => Household::factory()->create(['name' => $label])->id]));
    $this->ab->seed(function (string $label): PersonHealth {
        $person = Person::query()->firstOrFail();
        app(RecordPersonHealth::class)($person->id, new PersonHealthInput("Allergie {$label}", true, $this->allergies->id));

        return PersonHealth::query()->sole();
    });
});

it('lists and counts only the health and the consents of the current wedding', function (): void {
    $this->ab->attackFromA(fn () => PersonHealth::query()->get());
    $this->ab->assertAggregateEquals(fn () => PersonHealth::query()->count(), 1);
    $this->ab->assertAggregateEquals(fn () => Consent::query()->count(), 1);
});

it('does not tell whether a person of another wedding has allergies', function (): void {
    expect($this->ab->inA(fn () => app(HasRecordedAllergies::class)($this->personB->id)))->toBeFalse()
        ->and($this->ab->inB(fn () => app(HasRecordedAllergies::class)($this->personB->id)))->toBeTrue();
});

it('refuses to write the health of a person of another wedding, or to drop the scope', function (): void {
    $this->ab->assertBlocked(fn () => app(RecordPersonHealth::class)($this->personB->id, new PersonHealthInput('Piraté', true, $this->allergies->id)), ModelNotFoundException::class);
    $this->ab->assertBlocked(fn () => PersonHealth::query()->withoutGlobalScopes()->get(), UnscopedWeddingQuery::class);
});

it('refuses an entry on behalf of a person of another wedding', function (): void {
    $input = new PersonHealthInput('Gluten', true, $this->allergies->id, $this->personB->id, true, $this->onBehalf->id);

    $this->ab->assertBlocked(fn () => app(RecordPersonHealth::class)($this->personA->id, $input), ModelNotFoundException::class);
});
