<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Public\Actions\UpdateHousehold;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Data\HouseholdMemberInput;
use App\Domains\Guests\Public\Exceptions\HouseholdChanged;
use Tests\Support\Tenancy\TenantAB;

/*
 * m160 : un formulaire de foyer ouvert avant le rattachement d'une personne (fiche d'une personne, « Rattacher à un foyer
 * existant ») ne doit pas la supprimer à l'enregistrement. Seuls les membres affichés (`seen_ids`) peuvent être retirés ;
 * si le foyer a changé depuis, la modification est refusée sans rien écrire.
 */

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->ab->seed(fn (string $label) => Household::factory()->create(['name' => $label]));

    $this->ab->actAsA();
    $this->editor = Membership::factory()->coOrganizer()->create(['person_id' => Person::factory()->create()->id])->user;
    $this->household = Household::factory()->create(['name' => 'Famille Martin']);
    $this->anna = Person::factory()->create(['first_name' => 'Anna', 'household_id' => $this->household->id]);
    $this->ben = Person::factory()->create(['first_name' => 'Ben', 'household_id' => $this->household->id]);
    $this->ab->actAsA();
});

function submittedMembers(Person ...$people): array
{
    return array_map(fn (Person $p): array => ['id' => $p->id, 'first_name' => $p->first_name, 'last_name' => 'Martin', 'kind' => 'adult', 'email' => null, 'phone' => null], array_values($people));
}

function householdUrlOf(Household $household): string
{
    return 'https://'.config('hosts.app').'/w/alpha/guests/households/'.$household->id;
}

it('keeps a person attached after the form was opened, and refuses the save', function (): void {
    $seen = [$this->anna->id, $this->ben->id];
    $late = $this->ab->inA(fn () => Person::factory()->create(['first_name' => 'Chloé', 'household_id' => $this->household->id]));

    $this->ab->inA(function () use ($seen): void {
        $input = new HouseholdInput('Famille renommée', null, null, [
            new HouseholdMemberInput($this->anna->id, 'Anna', 'Martin', PersonKind::Adult, null, null),
            new HouseholdMemberInput($this->ben->id, 'Ben', 'Martin', PersonKind::Adult, null, null),
        ], $seen);

        expect(fn () => app(UpdateHousehold::class)($this->editor, $this->household->id, $input))->toThrow(HouseholdChanged::class);
    });

    $this->ab->inA(fn () => expect(Person::query()->whereKey($late->id)->exists())->toBeTrue()
        ->and(Household::query()->findOrFail($this->household->id)->name)->toBe('Famille Martin'));
});

it('refuses every removal when the form did not say what it displayed', function (): void {
    $this->ab->inA(function (): void {
        $input = new HouseholdInput('Famille Martin', null, null, [
            new HouseholdMemberInput($this->anna->id, 'Anna', 'Martin', PersonKind::Adult, null, null),
        ]);

        expect(fn () => app(UpdateHousehold::class)($this->editor, $this->household->id, $input))->toThrow(HouseholdChanged::class)
            ->and(Person::query()->where('household_id', $this->household->id)->count())->toBe(2);
    });
});

it('refuses a member that left the household since the form was opened instead of answering 404', function (): void {
    $elsewhere = $this->ab->inA(fn () => Household::factory()->create(['name' => 'Autre foyer']));
    $this->ab->inA(fn () => $this->ben->forceFill(['household_id' => $elsewhere->id])->save());

    $this->actingAs($this->editor)
        ->put(householdUrlOf($this->household), ['name' => 'Famille Martin', 'email' => null, 'phone' => null, 'seen_ids' => [$this->anna->id, $this->ben->id], 'members' => submittedMembers($this->anna, $this->ben)])
        ->assertSessionHasErrors(['household' => __('guests.household_changed')]);

    $this->ab->inA(fn () => expect(Person::query()->findOrFail($this->ben->id)->household_id)->toBe($elsewhere->id));
});

it('answers with a household error over HTTP and deletes nobody', function (): void {
    $late = $this->ab->inA(fn () => Person::factory()->create(['first_name' => 'Chloé', 'household_id' => $this->household->id]));

    $this->actingAs($this->editor)
        ->put(householdUrlOf($this->household), ['name' => 'Famille Martin', 'email' => null, 'phone' => null, 'seen_ids' => [$this->anna->id, $this->ben->id], 'members' => submittedMembers($this->anna, $this->ben)])
        ->assertSessionHasErrors(['household' => __('guests.household_changed')]);

    $this->ab->inA(fn () => expect(Person::query()->where('household_id', $this->household->id)->count())->toBe(3)
        ->and(Person::query()->whereKey($late->id)->exists())->toBeTrue());
});

it('still removes a person the form displayed', function (): void {
    $this->actingAs($this->editor)
        ->put(householdUrlOf($this->household), ['name' => 'Famille Martin', 'email' => null, 'phone' => null, 'seen_ids' => [$this->anna->id, $this->ben->id], 'members' => submittedMembers($this->anna)])
        ->assertSessionHasNoErrors();

    $this->ab->inA(fn () => expect(Person::query()->where('household_id', $this->household->id)->pluck('id')->all())->toBe([$this->anna->id]));
});

it('rejects an id of B in seen_ids and members over HTTP and leaves B intact (A/B)', function (): void {
    $personB = $this->ab->inB(fn () => Person::factory()->create());

    $this->actingAs($this->editor)
        ->put(householdUrlOf($this->household), ['name' => 'Famille Martin', 'email' => null, 'phone' => null, 'seen_ids' => [$this->anna->id, $personB->id], 'members' => submittedMembers($this->anna, $personB)])
        ->assertSessionHasErrors(['members.1.id']);

    $this->ab->assertBIntact();
    $this->ab->inA(fn () => expect(Person::query()->where('household_id', $this->household->id)->count())->toBe(2));
});
