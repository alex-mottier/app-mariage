<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Public\Actions\UpdateHousehold;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Data\HouseholdMemberInput;
use App\Domains\Guests\Public\Exceptions\PlusOneRefused;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 32c2 : le +1 dans le back-office. Case envoyée avec « Enregistrer » (création et modification, même transaction), refus
 * en 422, m169 (retirer du foyer la personne dont le +1 reste est refusé), affichage « +1 accordé » / nom du +1 / « +1 de ».
 * Le +1 est créé par modèle (la saisie par l'invité est la 32d). S5 : A/B.
 */

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    $this->household = Household::factory()->create(['name' => 'Famille Martin', 'email' => 'martin@example.test']);
    $this->marie = Person::factory()->create(['first_name' => 'Marie', 'last_name' => 'Martin', 'household_id' => $this->household->id]);
    $this->paul = new Person;
    $this->paul->fill(['first_name' => 'Paul', 'last_name' => 'Durand', 'kind' => PersonKind::Adult]);
    $this->paul->household_id = $this->household->id;
    $this->paul->plus_one_of = $this->marie->id;
    $this->paul->save();
    Person::query()->whereKey($this->marie->id)->update(['plus_one_allowed' => true]);
    $this->base = 'https://'.config('hosts.app').'/w/alpha/guests';
    $this->props = fn (string $query) => $this->actingAs($this->user)
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/'))])
        ->get($this->base.$query)->assertOk()->json('props');
    $this->fresh = fn (Person $person) => $this->ab->inA(fn () => Person::query()->findOrFail($person->id));
    $this->ab->actAsA();
});

it('shows the allowance, the name of the plus-one and "plus-one of" in the person sheet', function (): void {
    $marie = ($this->props)('?panel=person:'.$this->marie->id)['person'];
    $paul = ($this->props)('?panel=person:'.$this->paul->id)['person'];

    expect($marie['plusOneAllowed'])->toBeTrue()->and($marie['plusOneName'])->toBe('Paul Durand')->and($marie['plusOneOfName'])->toBeNull()
        ->and($paul['plusOneAllowed'])->toBeFalse()->and($paul['plusOneName'])->toBeNull()->and($paul['plusOneOfName'])->toBe('Marie');
});

it('shows the same in the list and in the household panel, even when a filter hides the other person', function (): void {
    $rows = collect(($this->props)('')['guests']['people'])->keyBy('name');
    $members = collect(($this->props)('?panel=household:'.$this->household->id)['household']['members'])->keyBy('firstName');

    expect($rows['Marie Martin']['plusOneName'])->toBe('Paul Durand')
        ->and($rows['Paul Durand']['plusOneOfName'])->toBe('Marie')
        ->and($members['Marie']['plusOneAllowed'])->toBeTrue()
        ->and($members['Paul']['plusOneOfName'])->toBe('Marie');
});

it('grants the allowance with a new guest from the form', function (): void {
    $this->actingAs($this->user)->post($this->base.'/people', ['first_name' => 'Léa', 'kind' => 'adult', 'plus_one_allowed' => true])->assertRedirect();

    $this->ab->actAsA();

    expect(Person::query()->where('first_name', 'Léa')->firstOrFail()->plus_one_allowed)->toBeTrue()
        ->and(AuditEvent::query()->where('action', AuditAction::PlusOneAllowanceSet->value)->count())->toBe(1);
});

it('grants and withdraws the allowance from the sheet of a person, and leaves it alone when not sent', function (): void {
    $lea = Person::factory()->create(['first_name' => 'Léa', 'household_id' => $this->household->id]);
    $url = $this->base.'/people/'.$lea->id;
    $payload = ['first_name' => 'Léa', 'kind' => 'adult'];

    $this->actingAs($this->user)->put($url, $payload + ['plus_one_allowed' => true])->assertRedirect();
    expect(($this->fresh)($lea)->plus_one_allowed)->toBeTrue();

    $this->actingAs($this->user)->put($url, $payload)->assertRedirect();
    expect(($this->fresh)($lea)->plus_one_allowed)->toBeTrue();

    $this->actingAs($this->user)->put($url, $payload + ['plus_one_allowed' => false])->assertRedirect();
    expect(($this->fresh)($lea)->plus_one_allowed)->toBeFalse();
});

it('refuses with 422 to withdraw the allowance while the plus-one exists, and writes nothing else', function (): void {
    $this->actingAs($this->user)->put($this->base.'/people/'.$this->marie->id, ['first_name' => 'Changée', 'kind' => 'adult', 'plus_one_allowed' => false])
        ->assertSessionHasErrors('plus_one_allowed');

    expect(($this->fresh)($this->marie)->plus_one_allowed)->toBeTrue()->and(($this->fresh)($this->marie)->first_name)->toBe('Marie');
});

it('refuses with 422 a non-boolean allowance and a plus-one that brings a plus-one', function (): void {
    $url = $this->base.'/people/'.$this->paul->id;

    $this->actingAs($this->user)->put($url, ['first_name' => 'Paul', 'kind' => 'adult', 'plus_one_allowed' => 'maybe'])->assertSessionHasErrors('plus_one_allowed');
    $this->actingAs($this->user)->put($url, ['first_name' => 'Paul', 'kind' => 'adult', 'plus_one_allowed' => true])->assertSessionHasErrors('plus_one_allowed');

    expect(($this->fresh)($this->paul)->plus_one_allowed)->toBeFalse();
});

it('accepts 1, 0, "1" and "0" as the allowance, never a 500, on create, update and household update', function (): void {
    $solo = Person::factory()->create(['first_name' => 'Solo', 'household_id' => Household::factory()->create()->id]);
    $person = fn (mixed $value) => ['first_name' => 'Solo', 'kind' => 'adult', 'plus_one_allowed' => $value];

    foreach ([1, 0, '1', '0'] as $value) {
        $expected = $value === 1 || $value === '1';

        $this->actingAs($this->user)->post($this->base.'/people', $person($value))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->user)->put($this->base.'/people/'.$solo->id, $person($value))->assertRedirect()->assertSessionHasNoErrors();
        expect(($this->fresh)($solo)->plus_one_allowed)->toBe($expected);

        $this->actingAs($this->user)->put($this->base.'/households/'.$solo->household_id, [
            'name' => 'Solo', 'seen_ids' => [$solo->id],
            'members' => [['id' => $solo->id, 'first_name' => 'Solo', 'kind' => 'adult', 'plus_one_allowed' => ! $expected]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->user)->put($this->base.'/households/'.$solo->household_id, [
            'name' => 'Solo', 'seen_ids' => [$solo->id],
            'members' => [['id' => $solo->id, 'first_name' => 'Solo', 'kind' => 'adult', 'plus_one_allowed' => $value]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        expect(($this->fresh)($solo)->plus_one_allowed)->toBe($expected);
    }
});

it('leaves the allowance alone when the household form does not send it', function (): void {
    Person::query()->whereKey($this->marie->id)->update(['plus_one_allowed' => true]);

    $this->actingAs($this->user)->put($this->base.'/households/'.$this->household->id, [
        'name' => 'Famille Martin', 'seen_ids' => [$this->marie->id, $this->paul->id],
        'members' => [
            ['id' => $this->marie->id, 'first_name' => 'Marie', 'kind' => 'adult'],
            ['id' => $this->paul->id, 'first_name' => 'Paul', 'kind' => 'adult'],
        ],
    ])->assertRedirect();

    expect(($this->fresh)($this->marie)->plus_one_allowed)->toBeTrue();
});

it('grants per member of a new household and reports a refusal on the members', function (): void {
    $member = fn (string $first, bool $allowed) => ['id' => null, 'first_name' => $first, 'kind' => 'adult', 'plus_one_allowed' => $allowed];

    $this->actingAs($this->user)->post($this->base.'/households', ['name' => 'Famille Roux', 'members' => [$member('Anne', true), $member('Luc', false)]])->assertRedirect();

    $this->ab->actAsA();

    expect(Person::query()->where('first_name', 'Anne')->firstOrFail()->plus_one_allowed)->toBeTrue()
        ->and(Person::query()->where('first_name', 'Luc')->firstOrFail()->plus_one_allowed)->toBeFalse();

    $this->actingAs($this->user)->put($this->base.'/households/'.$this->household->id, [
        'name' => 'Famille Martin', 'seen_ids' => [$this->marie->id, $this->paul->id],
        'members' => [
            ['id' => $this->marie->id, 'first_name' => 'Marie', 'kind' => 'adult', 'plus_one_allowed' => false],
            ['id' => $this->paul->id, 'first_name' => 'Paul', 'kind' => 'adult'],
        ],
    ])->assertSessionHasErrors('members');

    expect(($this->fresh)($this->marie)->plus_one_allowed)->toBeTrue();
});

describe('m169: removing the person who brings a plus-one', function (): void {
    beforeEach(function (): void {
        $this->input = fn (array $members) => new HouseholdInput('Famille Martin', null, null, $members, [$this->marie->id, $this->paul->id]);
        $this->keep = fn (Person $person) => new HouseholdMemberInput($person->id, $person->first_name, $person->last_name, PersonKind::Adult, null, null);
    });

    it('refuses to remove her while the plus-one stays, writing nothing', function (): void {
        expect(fn () => app(UpdateHousehold::class)($this->user, $this->household->id, ($this->input)([($this->keep)($this->paul)])))->toThrow(PlusOneRefused::class, 'cannot be removed');

        expect(($this->fresh)($this->marie))->not->toBeNull()->and(Person::query()->count())->toBe(2);
    });

    it('lets the plus-one leave alone, or leave together with her', function (): void {
        app(UpdateHousehold::class)($this->user, $this->household->id, ($this->input)([($this->keep)($this->marie)]));
        expect(Person::query()->count())->toBe(1);
    });

    it('keeps the allowance when the plus-one is removed alone, and accepts a new plus-one afterwards (A1)', function (): void {
        app(UpdateHousehold::class)($this->user, $this->household->id, ($this->input)([($this->keep)($this->marie)]));

        $next = new Person;
        $next->fill(['first_name' => 'Léa', 'last_name' => 'Roux', 'kind' => PersonKind::Adult]);
        $next->household_id = $this->household->id;
        $next->plus_one_of = $this->marie->id;
        $next->save();

        expect(($this->fresh)($this->marie)->plus_one_allowed)->toBeTrue()
            ->and(Person::query()->where('plus_one_of', $this->marie->id)->pluck('first_name')->all())->toBe(['Léa']);
    });

    it('lets both leave in one request', function (): void {
        $extra = Person::factory()->create(['first_name' => 'Zoé', 'household_id' => $this->household->id]);

        app(UpdateHousehold::class)($this->user, $this->household->id, new HouseholdInput('Famille Martin', null, null, [($this->keep)($extra)], [$this->marie->id, $this->paul->id, $extra->id]));

        expect(Person::query()->pluck('first_name')->all())->toBe(['Zoé']);
    });
});

it('never shows the plus-ones of wedding B to A (S5)', function (): void {
    $this->ab->seed(fn (string $label) => Person::factory()->create(['first_name' => $label, 'plus_one_allowed' => true]));
    $this->ab->actAsA();

    expect(json_encode(($this->props)('')['guests']['people']))->not->toContain('"B"');
});
