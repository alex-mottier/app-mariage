<?php

declare(strict_types=1);

use App\Domains\Compliance\Public\Queries\ListRetentionRules;
use App\Domains\Core\Internal\Household;
use App\Domains\Guests\Internal\AccessLog;
use App\Domains\Guests\Public\Actions\RecordAccess;
use App\Domains\Guests\Public\Data\AccessKind;
use App\Support\Tenancy\MissingWeddingContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 28b (S1) : journal des accès d'un foyer, aperçus des messageries distingués des visites.
 */

const WHATSAPP_UA = 'WhatsApp/2.23.20.0 A';
const SAFARI_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->household = $this->ab->inA(fn () => Household::factory()->create());
});

it('logs a real visit as opened', function (): void {
    $kind = $this->ab->inA(fn () => app(RecordAccess::class)($this->household->id, AccessKind::Opened, SAFARI_UA));

    expect($kind)->toBe(AccessKind::Opened);

    $log = $this->ab->inA(fn () => AccessLog::query()->sole());
    expect($log->kind)->toBe(AccessKind::Opened)
        ->and($log->agent)->toBeNull()
        ->and($log->household_id)->toBe($this->household->id)
        ->and($log->wedding_id)->toBe($this->ab->a->id);
});

it('marks a messaging preview robot as preview and keeps only its name', function (): void {
    $kind = $this->ab->inA(fn () => app(RecordAccess::class)($this->household->id, AccessKind::Opened, WHATSAPP_UA));

    expect($kind)->toBe(AccessKind::Preview);

    $row = (array) DB::table('access_logs')->first();
    expect($row['kind'])->toBe('preview')
        ->and($row['agent'])->toBe('whatsapp')
        ->and(implode('|', $row))->not->toContain('2.23.20');
});

it('keeps an answer as answered', function (): void {
    $kind = $this->ab->inA(fn () => app(RecordAccess::class)($this->household->id, AccessKind::Answered, SAFARI_UA));

    expect($kind)->toBe(AccessKind::Answered);
});

it('never stores a token, a hash, an IP or a raw user agent', function (): void {
    expect(Schema::getColumnListing('access_logs'))
        ->toEqualCanonicalizing(['id', 'wedding_id', 'household_id', 'kind', 'agent', 'created_at']);

    $parameters = array_map(
        fn (ReflectionParameter $p): string => $p->getName(),
        (new ReflectionMethod(RecordAccess::class, '__invoke'))->getParameters(),
    );
    expect($parameters)->toBe(['householdId', 'kind', 'userAgent']);

    $this->ab->inA(fn () => app(RecordAccess::class)($this->household->id, AccessKind::Opened, SAFARI_UA.' token-abc123'));
    expect(implode('|', (array) DB::table('access_logs')->first()))->not->toContain('abc123')->not->toContain('Safari');
});

it('is covered by the access_logs retention rule', function (): void {
    $rule = collect(app(ListRetentionRules::class)())->firstWhere('key', 'access_logs');

    expect($rule->interval)->toBe('P90D')
        ->and($rule->anchor->value)->toBe('created_at')
        ->and(Schema::hasColumn('access_logs', 'created_at'))->toBeTrue();
});

it('refuses to write without a wedding context', function (): void {
    app(RecordAccess::class)($this->household->id, AccessKind::Opened);
})->throws(MissingWeddingContext::class);

it('answers a malformed household id as not found, before any query', function (): void {
    $this->ab->inA(fn () => app(RecordAccess::class)('not-a-uuid', AccessKind::Opened));
})->throws(ModelNotFoundException::class);

describe('tenant isolation (A/B)', function (): void {
    it('refuses at database level a row of A that points to a household of B', function (): void {
        [, $b] = $this->ab->seed(fn (string $label) => Household::factory()->create(['name' => $label]));

        $this->ab->inA(function () use ($b): void {
            $log = new AccessLog;
            $log->household_id = $b->id;
            $log->kind = AccessKind::Opened;

            expect(fn () => DB::transaction(fn () => $log->save()))->toThrow(QueryException::class);
        });

        expect(DB::table('access_logs')->count())->toBe(0);
    });

    it('deletes the access log entries with their household', function (): void {
        $this->ab->inA(fn () => app(RecordAccess::class)($this->household->id, AccessKind::Opened));

        DB::table('households')->where('id', $this->household->id)->delete();

        expect(DB::table('access_logs')->count())->toBe(0);
    });

    it('does not let A log an access on a household of B', function (): void {
        [, $b] = $this->ab->seed(fn (string $label) => Household::factory()->create(['name' => $label]));

        $this->ab->assertBlocked(
            fn (TenantAB $ab) => app(RecordAccess::class)($b->id, AccessKind::Opened, SAFARI_UA),
            ModelNotFoundException::class,
        );

        expect(DB::table('access_logs')->count())->toBe(0);
    });

    it('never exposes the access log entries of B to A', function (): void {
        $this->ab->seed(fn (string $label) => tap(new AccessLog, function (AccessLog $log) use ($label): void {
            $log->household_id = Household::factory()->create()->id;
            $log->kind = AccessKind::Preview;
            $log->agent = $label;
            $log->save();
        }));

        $this->ab->attackFromA(fn (TenantAB $ab) => AccessLog::query()->get());

        expect($this->ab->inA(fn () => AccessLog::query()->count()))->toBe(1);
    });

    it('never lets a recent access of one wedding dedupe an access of the other (m93)', function (): void {
        $householdB = $this->ab->inB(fn () => Household::factory()->create());

        $this->ab->inA(fn () => app(RecordAccess::class)($this->household->id, AccessKind::Opened, SAFARI_UA));
        $this->ab->inB(fn () => app(RecordAccess::class)($householdB->id, AccessKind::Opened, SAFARI_UA));

        expect($this->ab->inA(fn () => AccessLog::query()->pluck('household_id')->all()))->toBe([$this->household->id])
            ->and($this->ab->inB(fn () => AccessLog::query()->pluck('household_id')->all()))->toBe([$householdB->id]);

        // Reverse order, on a fresh pair: B first, then A.
        $this->ab->inA(fn () => AccessLog::query()->delete());
        $this->ab->inB(fn () => AccessLog::query()->delete());

        $this->ab->inB(fn () => app(RecordAccess::class)($householdB->id, AccessKind::Opened, SAFARI_UA));
        $this->ab->inA(fn () => app(RecordAccess::class)($this->household->id, AccessKind::Opened, SAFARI_UA));

        expect($this->ab->inA(fn () => AccessLog::query()->count()))->toBe(1)
            ->and($this->ab->inB(fn () => AccessLog::query()->count()))->toBe(1);
    });
});
