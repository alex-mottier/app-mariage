<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Public\Actions\CreateHousehold;
use App\Domains\Guests\Public\Actions\UpdateHousehold;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Data\HouseholdMemberInput;
use App\Domains\Guests\Public\Queries\ShowHousehold;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 57a : adresse postale facultative d'un foyer (stockage, saisie dans la fiche). Mariage du contexte seulement (S5, A/B).
 */

describe('household address', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
        $this->user = Membership::factory()->create()->user;
        $this->member = fn (?string $id = null): HouseholdMemberInput => new HouseholdMemberInput($id, 'Marie', 'Martin', PersonKind::Adult, null, null);
    });

    it('stores the address on create and shows it in the household data', function (): void {
        $id = app(CreateHousehold::class)(new HouseholdInput('Famille Martin', null, null, [($this->member)()], address: 'Rue du Lac 4, 1800 Vevey'), $this->user);

        expect(Household::query()->findOrFail($id)->address)->toBe('Rue du Lac 4, 1800 Vevey')
            ->and(app(ShowHousehold::class)($id)?->address)->toBe('Rue du Lac 4, 1800 Vevey');
    });

    it('keeps the address optional', function (): void {
        $id = app(CreateHousehold::class)(new HouseholdInput('Famille Martin', null, null, [($this->member)()]), $this->user);

        expect(Household::query()->findOrFail($id)->address)->toBeNull();
    });

    it('replaces or clears the address on update', function (): void {
        $id = app(CreateHousehold::class)(new HouseholdInput('Famille Martin', null, null, [($this->member)()], address: 'Ancienne rue 1'), $this->user);
        $personId = Household::query()->findOrFail($id)->people()->firstOrFail()->id;

        app(UpdateHousehold::class)($this->user, $id, new HouseholdInput('Famille Martin', null, null, [($this->member)($personId)], [$personId], 'Nouvelle rue 2'));
        expect(Household::query()->findOrFail($id)->address)->toBe('Nouvelle rue 2');

        app(UpdateHousehold::class)($this->user, $id, new HouseholdInput('Famille Martin', null, null, [($this->member)($personId)], [$personId]));
        expect(Household::query()->findOrFail($id)->address)->toBeNull();
    });

    it('never shows the address of another wedding (S5)', function (): void {
        $this->ab->seed(fn (string $label) => Household::query()->create(['name' => 'Foyer '.$label, 'address' => 'Adresse '.$label]));

        $this->ab->attackFromA(fn (TenantAB $ab) => Household::query()->get(['id', 'name', 'address']));

        $this->ab->actAsA();

        expect(Household::query()->pluck('address')->all())->toBe(['Adresse A']);
    });
});

describe('household address form', function (): void {
    beforeEach(function (): void {
        $this->withoutVite();
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
        $this->user = Membership::factory()->create()->user;
        $this->ab->actAsA();
        $this->url = 'https://'.config('hosts.app').'/w/alpha/guests/households';
        $this->payload = fn (array $extra = []): array => ['name' => 'Famille Martin', 'email' => null, 'phone' => null, 'seen_ids' => [], 'members' => [['id' => null, 'first_name' => 'Marie', 'last_name' => 'Martin', 'kind' => 'adult', 'email' => null, 'phone' => null]], ...$extra];
    });

    it('saves a trimmed address and exposes it in the panel props', function (): void {
        $this->actingAs($this->user)->post($this->url, ($this->payload)(['address' => 'Rue du Lac 4, 1800 Vevey']))->assertRedirect();
        $this->ab->actAsA();
        $id = Household::query()->firstOrFail()->id;

        $props = $this->actingAs($this->user)
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/'))])
            ->get('https://'.config('hosts.app').'/w/alpha/guests?panel=household:'.$id)->assertOk()
            ->json('props');

        expect($props['household']['address'])->toBe('Rue du Lac 4, 1800 Vevey');
    });

    it('refuses an address over 300 characters and a non-string address', function (): void {
        $this->actingAs($this->user)->postJson($this->url, ($this->payload)(['address' => str_repeat('a', 301)]))->assertUnprocessable()->assertJsonValidationErrors('address');
        $this->actingAs($this->user)->postJson($this->url, ($this->payload)(['address' => ['x']]))->assertUnprocessable()->assertJsonValidationErrors('address');

        $this->ab->actAsA();

        expect(Household::query()->count())->toBe(0);
    });
});
