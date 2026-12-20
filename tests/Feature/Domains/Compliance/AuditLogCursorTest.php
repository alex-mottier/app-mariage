<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Compliance\Public\Queries\ListAuditLog;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use Carbon\CarbonInterface;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 55c3 (S9) : pagination par curseur du journal d'audit. Ordre stable (date puis identifiant), sans doublon ni trou ;
 * un curseur illisible est refusé ; un curseur d'un autre mariage ne fait rien fuiter (A/B).
 */

function cursorLogUrl(string $slug, ?string $cursor = null): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/audit-log'.($cursor === null ? '' : '?cursor='.urlencode($cursor));
}

/** Insère $count événements au même instant (le pire cas pour l'ordre : tout se joue sur l'identifiant). */
function seedAuditEvents(int $count, ?CarbonInterface $at = null): void
{
    $at ??= now();

    for ($i = 0; $i < $count; $i++) {
        $event = new AuditEvent;
        $event->forceFill(['by_platform_admin' => false, 'action' => AuditAction::InvitationLinkRevoked, 'meta' => []]);
        $event->created_at = $at;
        $event->save();
    }
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->couple = User::factory()->create(['name' => 'Camille Mariée']);
    $this->userB = User::factory()->create(['name' => 'Zoé Autre']);

    $this->ab->inA(fn () => Membership::factory()->create(['user_id' => $this->couple->id, 'person_id' => Person::factory()->create()->id]));
    $this->ab->inB(fn () => Membership::factory()->create(['user_id' => $this->userB->id, 'person_id' => Person::factory()->create()->id]));
});

it('walks 250 events with identical dates page by page: no duplicate, no gap, stable order, no cursor at the end', function (): void {
    $this->ab->inA(function (): void {
        seedAuditEvents(100, now()->subMinute());
        seedAuditEvents(150);
    });

    $this->ab->inA(function (): void {
        $ids = [];
        $sizes = [];
        $cursor = null;

        do {
            $page = app(ListAuditLog::class)($this->couple, $cursor);
            $sizes[] = count($page->entries);
            array_push($ids, ...array_map(fn ($entry) => $entry->id, $page->entries));
            $cursor = $page->nextCursor;
        } while ($cursor !== null);

        $expected = AuditEvent::query()->orderByDesc('created_at')->orderByDesc('id')->pluck('id')->all();

        expect($sizes)->toBe([50, 50, 50, 50, 50])
            ->and($ids)->toBe($expected)
            ->and(array_unique($ids))->toHaveCount(250);
    });
});

it('walks back with the previous cursor over the same pages, and numbers them', function (): void {
    $this->ab->inA(function (): void {
        seedAuditEvents(100, now()->subMinute());
        seedAuditEvents(70);
    });

    $this->ab->inA(function (): void {
        $forward = [];
        $cursor = null;

        do {
            $page = app(ListAuditLog::class)($this->couple, $cursor);
            $forward[] = $page;
            $cursor = $page->nextCursor;
        } while ($cursor !== null);

        $backward = [end($forward)];

        while (($previous = end($backward)->previousCursor) !== null) {
            $backward[] = app(ListAuditLog::class)($this->couple, $previous);
        }

        $ids = fn (array $pages): array => array_map(fn ($p) => array_map(fn ($e) => $e->id, $p->entries), $pages);

        expect(array_reverse($ids($backward)))->toBe($ids($forward))
            ->and(array_map(fn ($p) => $p->page, $forward))->toBe([1, 2, 3, 4])
            ->and(array_map(fn ($p) => $p->pageCount, $forward))->toBe([4, 4, 4, 4])
            ->and($forward[0]->previousCursor)->toBeNull()
            ->and(end($forward)->nextCursor)->toBeNull()
            ->and(count(end($forward)->entries))->toBe(20);
    });
});

it('gives no cursor when the whole log fits in one page', function (): void {
    $this->ab->inA(fn () => seedAuditEvents(ListAuditLog::LIMIT));

    $page = $this->ab->inA(fn () => app(ListAuditLog::class)($this->couple));

    expect($page->entries)->toHaveCount(50)->and($page->nextCursor)->toBeNull()->and($page->previousCursor)->toBeNull()
        ->and($page->page)->toBe(1)->and($page->pageCount)->toBe(1);
});

it('keeps a link regeneration reachable through "Suivant" after more than 100 later events', function (): void {
    $this->ab->inA(function (): void {
        $this->travel(-1)->hour();
        app(RecordAuditEvent::class)(AuditAction::InvitationLinkRegenerated, $this->couple, null, []);
        $this->travelBack();
        seedAuditEvents(120);
    });

    $props = $this->actingAs($this->couple)->get(cursorLogUrl('alpha'))->assertOk()->viewData('page')['props'];

    expect(array_column($props['entries'], 'action'))->not->toContain('invitation_link.regenerated')
        ->and($props['entries'])->toHaveCount(50)
        ->and($props['previousCursor'])->toBeNull()
        ->and([$props['page'], $props['pageCount']])->toBe([1, 3]);

    $second = $this->actingAs($this->couple)->get(cursorLogUrl('alpha', $props['nextCursor']))->assertOk()->viewData('page')['props'];

    $this->actingAs($this->couple)->get(cursorLogUrl('alpha', $second['nextCursor']))->assertOk()
        ->assertInertia(fn ($page) => $page->has('entries', 21)
            ->where('entries.20.action', 'invitation_link.regenerated')
            ->where('nextCursor', null)
            ->where('page', 3)
            ->where('pageCount', 3)
            ->whereNot('previousCursor', null));
});

it('replaces the list on each page instead of merging it on the client', function (): void {
    $this->ab->inA(fn () => seedAuditEvents(101));

    $page = $this->actingAs($this->couple)->get(cursorLogUrl('alpha'))->assertOk()->viewData('page');

    expect($page['mergeProps'] ?? [])->toBe([]);
});

it('refuses an unreadable cursor with a validation error and leaks nothing', function (string $cursor): void {
    $this->ab->inA(fn () => seedAuditEvents(3));

    $this->actingAs($this->couple)->getJson(cursorLogUrl('alpha', $cursor))->assertUnprocessable()->assertJsonValidationErrors('cursor');
})->with([
    'not base64' => ['%%%'],
    'not json' => [rtrim(base64_encode('hello'), '=')],
    'wrong shape' => [rtrim(base64_encode('{"a":1}'), '=')],
    'bad date' => [rtrim(base64_encode('["tomorrow","018f0000-0000-7000-8000-000000000000"]'), '=')],
    'bad id' => [rtrim(base64_encode('["2026-12-20 10:00:00","not-a-uuid"]'), '=')],
    'bad direction' => [rtrim(base64_encode('["2026-12-20 10:00:00","018f0000-0000-7000-8000-000000000000","sideways"]'), '=')],
    'too long' => [str_repeat('a', 201)],
]);

it('does not leak anything when a cursor was issued for another wedding, either direction (A/B)', function (string $direction): void {
    $this->ab->inA(fn () => seedAuditEvents(55, now()->subMinutes(10)));
    $cursorB = $this->ab->inB(function () use ($direction): string {
        seedAuditEvents(105);
        $log = app(ListAuditLog::class);

        return $direction === 'next' ? $log($this->userB)->nextCursor : $log($this->userB, $log($this->userB)->nextCursor)->previousCursor;
    });
    $idsB = $this->ab->inB(fn () => AuditEvent::query()->pluck('id')->all());

    $this->ab->attackOverHttp(fn () => $this->actingAs($this->couple)->get(cursorLogUrl('alpha', $cursorB)));
    $response = $this->ab->returned;

    $entries = $response->viewData('page')['props']['entries'];
    $idsA = $this->ab->inA(fn () => AuditEvent::query()->pluck('id')->all());

    expect(array_intersect(array_column($entries, 'id'), $idsB))->toBe([])
        ->and(array_diff(array_column($entries, 'id'), $idsA))->toBe([]);
})->with(['next', 'previous']);
