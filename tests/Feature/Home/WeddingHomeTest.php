<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Home\Public\Data\NextActionKey;
use App\Domains\Home\Public\Queries\GetWeddingHome;
use App\Models\User;
use App\Support\Tenancy\MissingWeddingContext;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 18f : l'Accueil d'un mariage. Données réelles seulement (prénoms, date, création, appartenances) ; les
 * prochaines actions se déduisent de ces faits, dans l'ordre, et rien d'un autre mariage ne sort (A/B).
 */

function weddingHomeUrl(string $slug): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug;
}

/** @return array<string, mixed> */
function homeProps(string $slug): array
{
    return test()->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])
        ->get(weddingHomeUrl($slug))->assertOk()->json();
}

it('lists the next actions in order when names, date and a second member are missing', function (): void {
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => Membership::factory()->create());

    $home = $ab->inA(fn () => app(GetWeddingHome::class)(true));

    expect($home->nextActions)->toBe([NextActionKey::PartnerNames, NextActionKey::WeddingDate, NextActionKey::InviteCoOrganizer])
        ->and($home->partnerOne)->toBeNull()
        ->and($home->date)->toBeNull();
});

it('proposes nothing once names, date and a co-organizer exist', function (): void {
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => Membership::factory()->create());
    $ab->inA(function () use ($ab): void {
        $ab->a->forceFill(['partner_one' => 'Léa', 'partner_two' => 'Marc', 'wedding_date' => '2027-06-13'])->save();
        Membership::factory()->coOrganizer()->create();
    });

    $home = $ab->inA(fn () => app(GetWeddingHome::class)(true));

    expect($home->nextActions)->toBe([])
        ->and($home->partnerOne)->toBe('Léa')
        ->and($home->date)->toBe('2027-06-13');
});

it('treats a blank name as missing and ignores a single filled name', function (): void {
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => Membership::factory()->coOrganizer()->create());
    $ab->inA(function () use ($ab): void {
        Membership::factory()->create();
        $ab->a->forceFill(['partner_one' => '  ', 'partner_two' => 'Marc', 'wedding_date' => '2027-06-13'])->save();
    });

    $home = $ab->inA(fn () => app(GetWeddingHome::class)(true));

    expect($home->partnerOne)->toBeNull()
        ->and($home->nextActions)->toBe([NextActionKey::PartnerNames]);
});

it('starts the timeline on the day the wedding was created', function (): void {
    Carbon::setTestNow('2026-12-04 10:00:00');
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => Membership::factory()->create());

    expect($ab->inA(fn () => app(GetWeddingHome::class)(true))->createdOn)->toBe('2026-12-04');

    Carbon::setTestNow();
});

it('exposes the venue when there is one, and null when it is blank', function (): void {
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => Membership::factory()->create());
    $ab->inA(fn () => $ab->a->forceFill(['venue' => ' Cully, Lavaux '])->save());
    $ab->inB(fn () => $ab->b->forceFill(['venue' => '   '])->save());

    expect($ab->inA(fn () => app(GetWeddingHome::class)(true))->venue)->toBe('Cully, Lavaux')
        ->and($ab->inB(fn () => app(GetWeddingHome::class)(true))->venue)->toBeNull();
});

it('refuses to read the home without a wedding context', function (): void {
    app(GetWeddingHome::class)(true);
})->throws(MissingWeddingContext::class);

it('serves the home of the wedding of the member only, never cached (A/B)', function (): void {
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => Membership::factory()->create());
    $ab->inA(fn () => $ab->a->forceFill(['partner_one' => 'Alice', 'partner_two' => 'Anton', 'wedding_date' => '2027-06-13'])->save());
    $ab->inB(fn () => $ab->b->forceFill(['partner_one' => 'Berthe', 'partner_two' => 'Bruno', 'wedding_date' => '2027-07-14'])->save());
    $member = $ab->inA(fn () => Membership::query()->firstOrFail()->user);

    $ab->attackOverHttp(fn () => $this->actingAs($member)->get(weddingHomeUrl('alpha')));
    $this->actingAs($member)->get(weddingHomeUrl('bravo'))->assertNotFound();

    $page = $this->actingAs($member)->get(weddingHomeUrl('alpha'))->assertOk();
    $props = homeProps('alpha');

    expect($props['component'])->toBe('wedding/home')
        ->and($props['props']['home']['partnerOne'])->toBe('Alice')
        ->and(array_keys($props['props']['home']))->toBe(['partnerOne', 'partnerTwo', 'date', 'createdOn', 'venue', 'nextActions'])
        ->and($page->headers->get('Cache-Control'))->toContain('no-store')
        ->and($page->getContent())->not->toContain('Berthe')->not->toContain('Bruno')->not->toContain('bravo')->not->toContain('2027-07-14')
        ->and(json_encode($props['props'], JSON_THROW_ON_ERROR))->not->toContain('Berthe')->not->toContain('Bruno')->not->toContain('bravo')->not->toContain('2027-07-14');
});

it('redirects a visitor and hides the home from an account without membership', function (): void {
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => Membership::factory()->create());
    $stranger = User::factory()->create();

    $this->get(weddingHomeUrl('alpha'))->assertRedirect();
    $this->actingAs($stranger)->get(weddingHomeUrl('alpha'))->assertNotFound();
});

it('hides the invite-a-co-organizer action from a member without team.manage (m36)', function (): void {
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => Membership::factory()->create());
    $ab->inA(fn () => $ab->a->forceFill(['partner_one' => 'Léa', 'partner_two' => 'Marc', 'wedding_date' => '2027-06-13'])->save());

    expect($ab->inA(fn () => app(GetWeddingHome::class)(false)->nextActions))->toBe([])
        ->and($ab->inA(fn () => app(GetWeddingHome::class)(true)->nextActions))->toBe([NextActionKey::InviteCoOrganizer]);

    $couple = $ab->inA(fn () => Membership::query()->firstOrFail()->user);
    $coOrganizer = User::factory()->create();
    $ab->inA(fn () => Membership::factory()->coOrganizer()->create(['user_id' => $coOrganizer->id]));
    $ab->inA(fn () => Membership::query()->where('user_id', $couple->id)->delete());

    // One member left, a co-organizer without team.manage: the action would apply by count, the right hides it.
    $this->actingAs($coOrganizer)->get(weddingHomeUrl('alpha'))->assertOk();
    expect(homeProps('alpha')['props']['home']['nextActions'])->not->toContain('inviteCoOrganizer');
});
