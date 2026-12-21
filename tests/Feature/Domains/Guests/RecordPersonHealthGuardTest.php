<?php

declare(strict_types=1);

use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Internal\Consent;
use App\Domains\Compliance\Public\Actions\PublishConsentText;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Compliance\Public\Exceptions\ConsentTextUnpublished;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\PersonHealth;
use App\Domains\Guests\Public\Actions\RecordPersonHealth;
use App\Domains\Guests\Public\Data\PersonHealthInput;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 34b1 (m378) : la garde de 34a passe avant la transaction, donc son entrée de journal survit au refus.
 */

beforeEach(function (): void {
    TenantAB::fresh()->actAsA();
    $this->person = Person::factory()->create(['household_id' => Household::factory()->create()->id]);
});

it('refuses and keeps the audit entry when a text is unpublished', function (): void {
    $text = app(PublishConsentText::class)('health_allergies', 'Seul texte publié');

    expect(fn () => app(RecordPersonHealth::class)($this->person->id, new PersonHealthInput('Arachides', true, $text->id)))
        ->toThrow(ConsentTextUnpublished::class);

    $event = AuditEvent::query()->sole();

    expect($event->action)->toBe(AuditAction::ConsentTextUnpublished)
        ->and($event->meta)->toBe(['purpose' => 'health_on_behalf'])
        ->and(PersonHealth::query()->count())->toBe(0)
        ->and(Consent::query()->count())->toBe(0);
});

it('still lets an erasure through when no text is published', function (): void {
    app(RecordPersonHealth::class)($this->person->id, new PersonHealthInput(null));

    expect(AuditEvent::query()->count())->toBe(0);
});
