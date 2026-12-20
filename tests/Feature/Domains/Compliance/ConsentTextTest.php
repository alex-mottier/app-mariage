<?php

declare(strict_types=1);

use App\Domains\Compliance\Internal\ConsentText;
use App\Domains\Compliance\Public\Actions\PublishConsentText;
use App\Domains\Compliance\Public\Actions\SyncConsentTexts;
use App\Domains\Compliance\Public\Queries\ShowConsentText;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;

/*
 * Tâche 44b (C2) : textes de consentement versionnés. Une version publiée n'est jamais modifiée ni supprimée ; un
 * changement de texte crée une nouvelle version ; l'ancienne reste lisible (preuve de ce qu'une personne a accepté).
 * La table est un catalogue de la plateforme (aucun `wedding_id`) : pas de test d'isolation A/B, la page publique est
 * testée pour deux mariages dans GuestPrivacyTest.
 */

it('publishes version 1 then a new version when the text changes, and keeps the old one readable', function (): void {
    $first = app(PublishConsentText::class)('health_allergies', 'Texte A');
    $second = app(PublishConsentText::class)('health_allergies', 'Texte B');

    expect($first->version)->toBe(1)
        ->and($second->version)->toBe(2)
        ->and(app(ShowConsentText::class)('health_allergies')?->body)->toBe('Texte B')
        ->and(app(ShowConsentText::class)('health_allergies', 1)?->body)->toBe('Texte A')
        ->and(app(ShowConsentText::class)('health_allergies', 3))->toBeNull()
        ->and(app(ShowConsentText::class)('unknown'))->toBeNull();
});

it('is idempotent: the same text twice makes no new version', function (): void {
    app(PublishConsentText::class)('health_on_behalf', 'Avec leur accord');
    $again = app(PublishConsentText::class)('health_on_behalf', 'Avec leur accord');

    expect($again->version)->toBe(1)->and(ConsentText::query()->count())->toBe(1);
});

it('versions each purpose on its own', function (): void {
    app(PublishConsentText::class)('health_allergies', 'A');
    $other = app(PublishConsentText::class)('health_on_behalf', 'B');

    expect($other->version)->toBe(1);
});

it('refuses an empty purpose or body', function (string $purpose, string $body): void {
    expect(fn () => app(PublishConsentText::class)($purpose, $body))->toThrow(InvalidArgumentException::class);
})->with([['', 'x'], ['health_allergies', '  ']]);

it('stores the exact text and its SHA-256', function (): void {
    $body = "Texte exact\navec accents é à";
    app(PublishConsentText::class)('health_allergies', $body);

    $row = ConsentText::query()->firstOrFail();

    expect($row->body)->toBe($body)->and($row->body_hash)->toBe(hash('sha256', $body));
});

describe('a published version is never modified (C2)', function (): void {
    beforeEach(function (): void {
        app(PublishConsentText::class)('health_allergies', 'Texte publié');
    });

    it('refuses to update or delete an instance', function (): void {
        $text = ConsentText::query()->firstOrFail();

        expect(function () use ($text): void {
            $text->body = 'Autre';
            $text->save();
        })->toThrow(LogicException::class)
            ->and(fn () => $text->delete())->toThrow(LogicException::class)
            ->and(fn () => $text->forceFill(['version' => 9])->save())->toThrow(LogicException::class);
    });

    it('refuses mass updates and deletes', function (): void {
        expect(fn () => ConsentText::query()->update(['body' => 'Autre']))->toThrow(LogicException::class)
            ->and(fn () => ConsentText::query()->delete())->toThrow(LogicException::class)
            ->and(fn () => ConsentText::query()->forceDelete())->toThrow(LogicException::class)
            ->and(fn () => ConsentText::query()->truncate())->toThrow(LogicException::class)
            ->and(fn () => ConsentText::query()->increment('version'))->toThrow(LogicException::class)
            ->and(fn () => ConsentText::query()->incrementEach(['version' => 1]))->toThrow(LogicException::class)
            ->and(fn () => ConsentText::query()->upsert([['id' => 'x', 'purpose' => 'p']], ['id']))->toThrow(LogicException::class)
            ->and(ConsentText::query()->firstOrFail()->body)->toBe('Texte publié');
    });

    it('has no mass-assignable attribute', function (): void {
        expect(fn () => ConsentText::query()->create(['purpose' => 'x', 'version' => 1, 'body' => 'x', 'body_hash' => 'x', 'published_at' => now()]))
            ->toThrow(MassAssignmentException::class);
    });

    it('refuses a second row with the same purpose and version', function (): void {
        $duplicate = new ConsentText;
        $duplicate->forceFill(['purpose' => 'health_allergies', 'version' => 1, 'body' => 'x', 'body_hash' => 'x', 'published_at' => now()]);

        expect(fn () => $duplicate->save())->toThrow(QueryException::class);
    });
});

it('syncs the configured texts, and publishes a new version only for a changed one', function (): void {
    config()->set('compliance.consent_texts', ['health_allergies' => 'Un', 'health_on_behalf' => 'Deux']);
    expect(app(SyncConsentTexts::class)())->toBe(2);
    app(SyncConsentTexts::class)();

    config()->set('compliance.consent_texts', ['health_allergies' => 'Un', 'health_on_behalf' => 'Deux bis']);
    app(SyncConsentTexts::class)();

    expect(ConsentText::query()->count())->toBe(3)
        ->and(app(ShowConsentText::class)('health_allergies')?->version)->toBe(1)
        ->and(app(ShowConsentText::class)('health_on_behalf')?->version)->toBe(2);
});

it('ships both provisional texts in the configuration, clearly marked', function (): void {
    $texts = config('compliance.consent_texts');

    expect($texts)->toHaveKeys(['health_allergies', 'health_on_behalf'])
        ->and($texts['health_on_behalf'])->toContain('avec leur accord')->toContain('[Texte provisoire]');
});

it('runs from the command', function (): void {
    $this->artisan('compliance:sync-consent-texts')->assertSuccessful();

    expect(ConsentText::query()->count())->toBe(count(config('compliance.consent_texts')));
});
