<?php

declare(strict_types=1);

pest()->group('front');

use App\Domains\Access\Public\Queries\ListWeddingsAsPlatformAdmin;
use App\Domains\Compliance\Internal\PlatformAuditEvent;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\UnscopedWeddingQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Support\Admin\ConsoleTotp;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 22b2b (S5, S11) : la console liste les mariages (prénoms, date), hors scope, par une porte auditée ; aucune donnée de santé.
 */

function listUrl(string $path = '/weddings'): string
{
    return 'https://'.config('hosts.admin').$path;
}

function listAdmin(): User
{
    $user = User::factory()->create(['password' => 'correct-horse-battery-9']);
    $user->forceFill(['is_platform_admin' => true])->save();

    return $user;
}

function listWedding(string $slug, ?string $one, ?string $two, ?string $date): void
{
    $wedding = new Wedding(['slug' => $slug, 'partner_one' => $one, 'partner_two' => $two, 'wedding_date' => $date]);
    $wedding->save();
}

it('lists every wedding with names and date, and audits the read', function (): void {
    listWedding('alpha', 'Léa', 'Marc', '2027-06-13');
    listWedding('bravo', 'Sofia', null, null);
    $admin = listAdmin();

    $rows = app(ListWeddingsAsPlatformAdmin::class)($admin);

    expect(array_map(fn ($row) => [$row->slug, $row->partnerOne, $row->partnerTwo, $row->date], $rows))
        ->toBe([['alpha', 'Léa', 'Marc', '2027-06-13'], ['bravo', 'Sofia', null, null]]);

    $event = PlatformAuditEvent::query()->sole();
    expect($event->action)->toBe(PlatformAuditAction::WeddingsListed)->and($event->user_id)->toBe($admin->id);
});

it('refuses an account that is not a platform admin, without reading or auditing', function (): void {
    listWedding('alpha', 'Léa', 'Marc', null);
    $user = User::factory()->create();

    expect(fn () => app(ListWeddingsAsPlatformAdmin::class)($user))->toThrow(AuthorizationException::class);
    expect(PlatformAuditEvent::query()->count())->toBe(0);
});

it('exposes only the allow-listed fields of a wedding', function (): void {
    listWedding('alpha', 'Léa', 'Marc', '2027-06-13');

    $row = app(ListWeddingsAsPlatformAdmin::class)(listAdmin())[0]->toArray();

    expect(array_keys($row))->toBe(['slug', 'partnerOne', 'partnerTwo', 'date']);
});

it('serves the list page to a signed-in admin, redirects a visitor, and renders the empty state', function (): void {
    $this->get(listUrl())->assertRedirect(listUrl('/login'));

    $admin = listAdmin();
    ConsoleTotp::enrol($admin);
    $this->actingAs($admin, 'admin')->withSession(ConsoleTotp::verifiedSession($admin));

    $this->get(listUrl())->assertOk()->assertInertia(fn ($page) => $page->component('weddings', false)->where('weddings', []));

    listWedding('alpha', 'Léa', 'Marc', '2027-06-13');
    $this->get(listUrl())->assertOk()->assertInertia(fn ($page) => $page->has('weddings', 1)->where('weddings.0.partnerOne', 'Léa'));
    expect(PlatformAuditEvent::query()->count())->toBe(2);
});

it('encrypts the Inertia history on the list page, which carries every wedding (A2)', function (): void {
    $admin = listAdmin();
    ConsoleTotp::enrol($admin);
    $this->actingAs($admin, 'admin')->withSession(ConsoleTotp::verifiedSession($admin));

    expect($this->get(listUrl())->assertOk()->viewData('page')['encryptHistory'] ?? null)->toBeTrue();
});

it('does not serve the list on the back-office host', function (): void {
    expect($this->get('https://'.config('hosts.app').'/weddings')->getStatusCode())->not->toBe(200);
});

it('keeps the wedding query closed to listing: only the audited door reads every wedding (A/B)', function (): void {
    $ab = TenantAB::fresh();

    $ab->assertBlocked(fn (TenantAB $ab) => Wedding::query()->get(), UnscopedWeddingQuery::class);
    $ab->assertBlocked(fn (TenantAB $ab) => Wedding::query()->where('partner_one', 'like', '%')->get(), UnscopedWeddingQuery::class);

    expect(PlatformAuditEvent::query()->count())->toBe(0);

    $rows = app(ListWeddingsAsPlatformAdmin::class)(listAdmin());

    expect(array_map(fn ($row) => $row->slug, $rows))->toContain('alpha', 'bravo')
        ->and(PlatformAuditEvent::query()->count())->toBe(1);
});
