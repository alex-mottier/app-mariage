<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Access\Public\Permission;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Tests\Support\Tenancy\TenantAB;

/*
 * S8 : props partagées Inertia = liste blanche minimale, distincte par hôte. Ces tests figent l'ensemble EXACT des
 * clés de premier niveau de chaque page : toute clé ajoutée (par un middleware, un package ou un développeur) fait
 * échouer le test et doit être justifiée ici.
 */

/**
 * @return array<string, mixed>
 */
function inertiaProps(string $url, ?User $as = null): array
{
    if ($as instanceof User) {
        test()->actingAs($as);
    }

    // Première requête HTML : le middleware fixe alors la version des assets, exigée par les requêtes Inertia.
    test()->get($url)->assertOk();

    return test()
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])
        ->get($url)
        ->assertOk()
        ->json('props');
}

function shellKeys(array $props): array
{
    $keys = array_keys($props);
    sort($keys);

    return $keys;
}

it('shares exactly the whitelisted props on the back-office, signed out', function (): void {
    $props = inertiaProps('https://'.config('hosts.app').'/');

    expect(shellKeys($props))->toBe(['auth', 'can', 'errors', 'name', 'weddings'])
        ->and($props['auth'])->toBe(['user' => null])
        ->and($props['weddings'])->toBe([]);
});

it('shares the user as a DTO with whitelisted fields only on the back-office', function (): void {
    $user = User::factory()->create();

    $props = inertiaProps('https://'.config('hosts.app').'/settings/appearance', $user);

    expect(shellKeys($props))->toBe(['auth', 'can', 'errors', 'name', 'weddings'])
        ->and(array_keys($props['auth']['user']))->toBe(['name', 'email', 'emailVerified'])
        ->and(json_encode($props))->not->toContain('password')->not->toContain('remember_token');
});

it('shares the weddings of the account as identity DTOs (slug, names, date), and nothing of the others', function (): void {
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => Membership::factory()->create());
    $member = User::factory()->create();
    $ab->inB(fn () => Membership::factory()->create(['user_id' => $member->id]));
    $ab->inA(fn () => Membership::factory()->create(['user_id' => $member->id]));
    $stranger = User::factory()->create();

    $both = inertiaProps('https://'.config('hosts.app').'/settings/appearance', $member);
    $none = inertiaProps('https://'.config('hosts.app').'/settings/appearance', $stranger);

    expect($both['weddings'])->toBe([
        ['slug' => 'alpha', 'partnerOne' => null, 'partnerTwo' => null, 'date' => null, 'pinRank' => null, 'recentRank' => null, 'venue' => null],
        ['slug' => 'bravo', 'partnerOne' => $ab->b->partner_one, 'partnerTwo' => $ab->b->partner_two, 'date' => null, 'pinRank' => null, 'recentRank' => null, 'venue' => null],
    ])
        ->and($none['weddings'])->toBe([]);
});

it('shares nothing about a wedding the account does not belong to: names, date and slug (A/B)', function (): void {
    $ab = TenantAB::fresh();
    // Fixed account name: a random faker name (e.g. « Bruno … ») would collide with the B partner name asserted absent below.
    $ab->seed(fn (string $label) => Membership::factory()->for(User::factory()->state(['name' => 'Member of A']))->create());
    $ab->inA(function () use ($ab): void {
        $ab->a->forceFill(['partner_one' => 'Alice', 'partner_two' => 'Anton', 'wedding_date' => '2027-06-13'])->save();
    });
    $ab->inB(function () use ($ab): void {
        $ab->b->forceFill(['partner_one' => 'Berthe', 'partner_two' => 'Bruno', 'wedding_date' => '2027-07-14'])->save();
    });
    $memberOfA = $ab->inA(fn () => Membership::query()->firstOrFail()->user);

    $ab->attackFromA(function () use ($memberOfA): array {
        return [
            inertiaProps('https://'.config('hosts.app').'/settings/appearance', $memberOfA),
            inertiaProps('https://'.config('hosts.app').'/w/alpha', $memberOfA),
        ];
    });

    $props = inertiaProps('https://'.config('hosts.app').'/settings/appearance', $memberOfA);
    $json = json_encode($props, JSON_THROW_ON_ERROR);

    // `recentRank` 1 : le compte vient d'ouvrir `/w/alpha` ci-dessus (ses récents, tâche 18e).
    expect($props['weddings'])->toBe([['slug' => 'alpha', 'partnerOne' => 'Alice', 'partnerTwo' => 'Anton', 'date' => '2027-06-13', 'pinRank' => null, 'recentRank' => 1, 'venue' => null]])
        ->and($json)->not->toContain('bravo')->not->toContain('Berthe')->not->toContain('Bruno')->not->toContain('2027-07-14');
});

it('shares `can` as one boolean per catalogue permission: all false outside a wedding, the resolved set inside (S9)', function (): void {
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => Membership::factory()->coOrganizer()->create());
    $coOrganizer = $ab->inA(fn () => Membership::query()->firstOrFail()->user);

    $outside = inertiaProps('https://'.config('hosts.app').'/settings/appearance', $coOrganizer);
    $inside = inertiaProps('https://'.config('hosts.app').'/w/alpha', $coOrganizer);

    $catalogue = array_map(fn (Permission $permission): string => $permission->value, Permission::cases());

    expect(array_keys($outside['can']['permissions']))->toBe($catalogue)
        ->and(array_values(array_unique($outside['can']['permissions'])))->toBe([false])
        ->and(array_keys($inside['can']['permissions']))->toBe($catalogue)
        ->and($inside['can']['permissions']['guests.edit'])->toBeTrue()
        ->and($inside['can']['permissions']['budget.view'])->toBeFalse()
        ->and($inside['can']['permissions']['site.publish'])->toBeFalse();
});

it('shares only the app name and errors on a guest site', function (): void {
    Wedding::factory()->published()->create(['slug' => 'demo']);

    $props = inertiaProps('https://demo.'.config('hosts.guest_domain').'/');

    // `wedding`, `household`, `rsvp` et `routes` (adresses des actions, 32b) sont des props de la page d'accueil invité (DTO), pas des props partagées ; `household`
    // est `null` sans session de foyer (31c).
    expect(shellKeys($props))->toBe(['errors', 'household', 'name', 'routes', 'rsvp', 'wedding'])
        ->and($props['household'])->toBeNull()
        ->and(array_keys($props['wedding']))->toBe(['partnerOne', 'partnerTwo']);
});

it('does not leak back-office props (auth) to guest sites even for a signed-in user', function (): void {
    Wedding::factory()->published()->create(['slug' => 'demo']);

    $props = inertiaProps('https://demo.'.config('hosts.guest_domain').'/', User::factory()->create());

    expect($props)->not->toHaveKeys(['auth']);
});

it('shares only the app name and errors on the admin host', function (): void {
    $props = inertiaProps('https://'.config('hosts.admin').'/login');

    expect(shellKeys($props))->toBe(['errors', 'name']);
});

it('shares `can.permissions` equal to the gate decision of every permission, for every preset (m59, S9)', function (MembershipPreset $preset): void {
    $ab = TenantAB::fresh();
    $user = $ab->inA(fn () => Membership::factory()->create(['preset' => $preset])->user);

    $shared = inertiaProps('https://'.config('hosts.app').'/w/alpha', $user)['can']['permissions'];

    $decided = $ab->inA(function () use ($user): array {
        $decided = [];

        foreach (Permission::cases() as $permission) {
            $decided[$permission->value] = Gate::forUser($user)->allows($permission->value);
        }

        return $decided;
    });

    // The menu (`guests.view` first) shows exactly what the gate lets through, for each permission of the catalogue.
    expect($shared)->toBe($decided)
        ->and($shared['guests.view'])->toBe(in_array(Permission::GuestsView, $preset->permissions(), true));
})->with(MembershipPreset::cases());
