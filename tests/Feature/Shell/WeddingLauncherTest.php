<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;
use Inertia\Inertia;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 18d : le lanceur « Mes mariages » est une page du back-office dont la liste est la prop partagée `weddings`
 * (`ListUserWeddings`). Test A/B : un compte membre de A seulement ne voit rien de B, ni dans les props ni dans la page.
 */

function launcherUrl(): string
{
    return 'https://'.config('hosts.app').'/weddings';
}

it('redirects a visitor to the login page', function (): void {
    $this->get(launcherUrl())->assertRedirect();
});

it('renders the launcher page with the account weddings only (A/B)', function (): void {
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => Membership::factory()->create());
    $ab->inA(function () use ($ab): void {
        $ab->a->forceFill(['partner_one' => 'Alice', 'partner_two' => 'Anton', 'wedding_date' => '2027-06-13'])->save();
    });
    $ab->inB(function () use ($ab): void {
        $ab->b->forceFill(['partner_one' => 'Berthe', 'partner_two' => 'Bruno', 'wedding_date' => '2027-07-14'])->save();
    });
    $memberOfA = $ab->inA(fn () => Membership::query()->firstOrFail()->user);
    expect($memberOfA)->toBeInstanceOf(User::class);
    // Un compte à un seul mariage n'a pas de page de choix (il est envoyé dans son back-office) : le compte de A en a deux.
    $charlie = Wedding::factory()->create(['slug' => 'charlie']);
    app(WeddingContext::class)->run($charlie, fn () => Membership::factory()->create(['user_id' => $memberOfA->id]));

    $ab->attackOverHttp(fn () => $this->actingAs($memberOfA)->get(launcherUrl()));

    $page = $this->actingAs($memberOfA)->get(launcherUrl())->assertOk();
    $props = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])
        ->get(launcherUrl())->assertOk()->json();

    expect($props['component'])->toBe('weddings/index')
        ->and($props['props']['weddings'])->toBe([
            ['slug' => 'alpha', 'partnerOne' => 'Alice', 'partnerTwo' => 'Anton', 'date' => '2027-06-13', 'pinRank' => null, 'recentRank' => null, 'venue' => null],
            ['slug' => 'charlie', 'partnerOne' => null, 'partnerTwo' => null, 'date' => null, 'pinRank' => null, 'recentRank' => null, 'venue' => null],
        ])
        ->and($page->getContent())->not->toContain('Berthe')->not->toContain('bravo');
});
