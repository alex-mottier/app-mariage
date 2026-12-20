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

        expect($sizes)->toBe([100, 100, 50])
            ->and($ids)->toBe($expected)
            ->and(array_unique($ids))->toHaveCount(250);
    });
});

it('gives no cursor when the whole log fits in one page', function (): void {
    $this->ab->inA(fn () => seedAuditEvents(ListAuditLog::LIMIT));

    $page = $this->ab->inA(fn () => app(ListAuditLog::class)($this->couple));

    expect($page->entries)->toHaveCount(100)->and($page->nextCursor)->toBeNull();
});

it('keeps a link regeneration reachable through "Voir plus" after more than 100 later events', function (): void {
    $this->ab->inA(function (): void {
        $this->travel(-1)->hour();
        app(RecordAuditEvent::class)(AuditAction::InvitationLinkRegenerated, $this->couple, null, []);
        $this->travelBack();
        seedAuditEvents(120);
    });

    $first = $this->actingAs($this->couple)->get(cursorLogUrl('alpha'))->assertOk();
    $firstActions = array_column($first->viewData('page')['props']['entries'], 'action');
    $cursor = $first->viewData('page')['props']['nextCursor'];

    expect($firstActions)->not->toContain('invitation_link.regenerated')->and($cursor)->toBeString();

    $this->actingAs($this->couple)->get(cursorLogUrl('alpha', $cursor))->assertOk()
        ->assertInertia(fn ($page) => $page->has('entries', 21)
            ->where('entries.20.action', 'invitation_link.regenerated')
            ->where('nextCursor', null));
});

it('merges the next page into the list on the client instead of replacing it', function (): void {
    $this->ab->inA(fn () => seedAuditEvents(101));

    $page = $this->actingAs($this->couple)->get(cursorLogUrl('alpha'))->assertOk()->viewData('page');

    expect($page['mergeProps'] ?? [])->toContain('entries')->not->toContain('nextCursor');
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
    'too long' => [str_repeat('a', 201)],
]);

it('does not leak anything when the cursor was issued for another wedding (A/B)', function (): void {
    $this->ab->inA(fn () => seedAuditEvents(105, now()->subMinutes(10)));
    $cursorB = $this->ab->inB(function (): string {
        seedAuditEvents(105);

        return app(ListAuditLog::class)($this->userB)->nextCursor;
    });
    $idsB = $this->ab->inB(fn () => AuditEvent::query()->pluck('id')->all());

    $this->ab->attackOverHttp(fn () => $this->actingAs($this->couple)->get(cursorLogUrl('alpha', $cursorB)));
    $response = $this->ab->returned;

    $entries = $response->viewData('page')['props']['entries'];
    $idsA = $this->ab->inA(fn () => AuditEvent::query()->pluck('id')->all());

    expect(array_intersect(array_column($entries, 'id'), $idsB))->toBe([])
        ->and(array_diff(array_column($entries, 'id'), $idsA))->toBe([]);
});
