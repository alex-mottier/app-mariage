<?php

declare(strict_types=1);

use App\Domains\Access\Public\Actions\CreateWeddingAsPlatformAdmin;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Core\Public\Actions\CreateWedding;
use App\Domains\Core\Public\Data\NewWeddingInput;
use App\Domains\Core\Public\Exceptions\InvalidWeddingInput;
use App\Domains\Core\Public\Exceptions\InvalidWeddingSlug;
use App\Domains\Core\Public\Exceptions\WeddingSlugTaken;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Support\Tenancy\TenantAB;
use Tests\Support\Tenancy\WeddingRows;

/*
 * Tâche 22b1 (S5, S11) : création d'un mariage depuis la console, dans son propre contexte, auditée. Test A/B : créer
 * `charlie` n'écrit ni ne lit rien dans `alpha` (A) ni `bravo` (B).
 */

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->admin = User::factory()->platformAdmin()->create();
});

function inWedding(Wedding $wedding, Closure $callback): mixed
{
    return app(WeddingContext::class)->run($wedding, $callback);
}

describe('CreateWedding', function (): void {
    it('creates the wedding with its first names, its date and the base events in its own context', function (): void {
        $wedding = app(CreateWedding::class)(new NewWeddingInput('charlie', ' Léa ', 'Marc', '2027-06-13'));

        expect($wedding->slug)->toBe('charlie')
            ->and($wedding->partner_one)->toBe('Léa')
            ->and($wedding->wedding_date?->toDateString())->toBe('2027-06-13')
            ->and($wedding->isPublished())->toBeFalse()
            ->and(inWedding($wedding, fn () => Event::query()->orderBy('name')->pluck('name')->all()))->toBe(['Cérémonie', 'Repas']);
    });

    it('accepts a date still to be defined', function (): void {
        $wedding = app(CreateWedding::class)(new NewWeddingInput('charlie', 'Léa', 'Marc'));

        expect($wedding->fresh()?->wedding_date)->toBeNull();
    });

    it('creates the events asked for, or none', function (): void {
        $custom = app(CreateWedding::class)(new NewWeddingInput('charlie', 'Léa', 'Marc', null, ['Brunch']));
        $none = app(CreateWedding::class)(new NewWeddingInput('delta', 'Léa', 'Marc', null, []));

        expect(inWedding($custom, fn () => Event::query()->pluck('name')->all()))->toBe(['Brunch'])
            ->and(inWedding($none, fn () => Event::query()->count()))->toBe(0);
    });

    it('refuses first names that are empty, too long, on several lines or hold control characters', function (string $name): void {
        expect(fn () => app(CreateWedding::class)(new NewWeddingInput('charlie', $name, 'Marc')))->toThrow(InvalidWeddingInput::class)
            ->and(fn () => app(CreateWedding::class)(new NewWeddingInput('charlie', 'Léa', $name)))->toThrow(InvalidWeddingInput::class)
            ->and(WeddingRows::slugs())->toBe(['alpha', 'bravo']);
    })->with(['empty' => ' ', 'long' => str_repeat('a', 61), 'newline' => "Léa\nMarc", 'control' => "Léa\u{0007}", 'separator' => "Léa\u{2028}Marc"]);

    it('refuses an unreadable date', function (string $date): void {
        expect(fn () => app(CreateWedding::class)(new NewWeddingInput('charlie', 'Léa', 'Marc', $date)))->toThrow(InvalidWeddingInput::class);
    })->with(['2027-02-30', '13/06/2027', '2027-6-13', 'demain']);

    it('refuses an invalid or taken slug, writing nothing', function (): void {
        expect(fn () => app(CreateWedding::class)(new NewWeddingInput('www', 'Léa', 'Marc')))->toThrow(InvalidWeddingSlug::class)
            ->and(fn () => app(CreateWedding::class)(new NewWeddingInput('alpha', 'Léa', 'Marc')))->toThrow(WeddingSlugTaken::class)
            ->and(WeddingRows::slugs())->toBe(['alpha', 'bravo'])
            ->and($this->ab->inA(fn () => Event::query()->count()))->toBe(0);
    });

    it('writes nothing in another wedding and reads nothing of it', function (): void {
        [$eventA, $eventB] = $this->ab->seed(fn (string $label) => Event::factory()->create(['name' => $label]));

        $charlie = app(CreateWedding::class)(new NewWeddingInput('charlie', 'Léa', 'Marc'));

        expect($this->ab->inA(fn () => Event::query()->pluck('name')->all()))->toBe(['A'])
            ->and(inWedding($this->ab->b, fn () => Event::query()->pluck('name')->all()))->toBe([$eventB->name])
            ->and(inWedding($charlie, fn () => Event::query()->pluck('name')->all()))->not->toContain('A', $eventB->name)
            ->and(app(WeddingContext::class)->has())->toBeFalse();
    });
});

describe('CreateWeddingAsPlatformAdmin', function (): void {
    it('audits the creation in the wedding created, as the platform admin, with the wedding as subject and no couple data', function (): void {
        $wedding = app(CreateWeddingAsPlatformAdmin::class)($this->admin, new NewWeddingInput('charlie', 'Léa', 'Marc', '2027-06-13'));

        $event = inWedding($wedding, fn () => AuditEvent::query()->sole());

        expect($event->action)->toBe(AuditAction::WeddingCreatedByAdmin)
            ->and($event->by_platform_admin)->toBeTrue()
            ->and($event->actor_user_id)->toBe((string) $this->admin->getKey())
            ->and($event->subject_type)->toBe('wedding')
            ->and($event->subject_id)->toBe($wedding->id)
            ->and($event->meta)->toBe([]);
    });

    it('refuses an account that is not a platform admin, writing nothing', function (): void {
        $user = User::factory()->create();

        expect(fn () => app(CreateWeddingAsPlatformAdmin::class)($user, new NewWeddingInput('charlie', 'Léa', 'Marc')))->toThrow(AuthorizationException::class)
            ->and(WeddingRows::slugs())->toBe(['alpha', 'bravo']);
    });

    it('leaves no wedding behind when the audit fails', function (): void {
        AuditEvent::creating(fn () => throw new RuntimeException('audit down'));

        expect(fn () => app(CreateWeddingAsPlatformAdmin::class)($this->admin, new NewWeddingInput('charlie', 'Léa', 'Marc')))->toThrow(RuntimeException::class)
            ->and(WeddingRows::slugs())->toBe(['alpha', 'bravo']);
    });

    it('writes no audit event in another wedding', function (): void {
        $wedding = app(CreateWeddingAsPlatformAdmin::class)($this->admin, new NewWeddingInput('charlie', 'Léa', 'Marc'));

        expect($this->ab->inA(fn () => AuditEvent::query()->count()))->toBe(0)
            ->and(inWedding($this->ab->b, fn () => AuditEvent::query()->count()))->toBe(0)
            ->and(inWedding($wedding, fn () => AuditEvent::query()->count()))->toBe(1);
    });
});

describe('RecordAuditEvent subject (m51)', function (): void {
    it('refuses a person of another wedding as the subject, writing nothing', function (): void {
        $personOfB = inWedding($this->ab->b, fn () => Person::factory()->create());

        $this->ab->inA(function () use ($personOfB): void {
            expect(fn () => app(RecordAuditEvent::class)(AuditAction::PlusOneAllowanceSet, null, $personOfB, ['allowed' => true]))->toThrow(InvalidArgumentException::class)
                ->and(AuditEvent::query()->count())->toBe(0);
        });
        expect(inWedding($this->ab->b, fn () => AuditEvent::query()->count()))->toBe(0);
    });

    it('refuses another wedding as the subject, accepts its own', function (): void {
        $this->ab->inA(function (): void {
            expect(fn () => app(RecordAuditEvent::class)(AuditAction::WeddingCreatedByAdmin, null, $this->ab->b))->toThrow(InvalidArgumentException::class);

            app(RecordAuditEvent::class)(AuditAction::WeddingCreatedByAdmin, null, $this->ab->a);

            expect(AuditEvent::query()->count())->toBe(1);
        });
    });
});
