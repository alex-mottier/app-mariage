<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ListAccountLinkedPeople;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Actions\DeleteHousehold;
use App\Domains\Guests\Public\Exceptions\HouseholdDeletionRefused;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy\AdvisoryLock;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 55a (m72, S9) : supprimer le foyer d'une personne liée à un compte ferait taire les grants de ses groupes (le
 * résolveur ignore les personnes supprimées) sans `team.manage` ni refus journalisé. Le foyer est refusé, et le refus journalisé.
 */

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->ab->seed(fn (string $label) => Household::factory()->create(['name' => $label]));

    $this->ab->actAsA();
    $this->editor = Membership::factory()->coOrganizer()->create(['person_id' => Person::factory()->create()->id])->user;
    $this->household = Household::factory()->create(['name' => 'Famille Martin']);
    $this->member = Person::factory()->create(['first_name' => 'Anna', 'household_id' => $this->household->id]);
    $this->friend = Person::factory()->create(['first_name' => 'Ben', 'household_id' => $this->household->id]);
    $this->account = Membership::factory()->coOrganizer()->create(['person_id' => $this->member->id])->user;
    $this->group = Group::factory()->create(['name' => 'Gestion']);
    $this->group->people()->attach($this->member->id);
    Grant::factory()->forGroup($this->group)->permission(Permission::BudgetView)->create();
    $this->ab->actAsA();
});

it('refuses to delete a household with a person linked to an account, keeps the group grants and logs the refusal', function (): void {
    $this->ab->inA(function (): void {
        expect(fn () => app(DeleteHousehold::class)($this->editor, $this->household->id))->toThrow(HouseholdDeletionRefused::class)
            ->and(Household::query()->count())->toBe(3)
            ->and(Person::query()->where('household_id', $this->household->id)->count())->toBe(2)
            ->and(app(ResolvePermissions::class)($this->account)->has(Permission::BudgetView))->toBeTrue();

        $event = AuditEvent::query()->sole();
        expect($event->action)->toBe(AuditAction::HouseholdDeleteRefused)
            ->and($event->actor_user_id)->toBe($this->editor->id)
            ->and($event->meta)->toBe(['rule' => 'linked_account']);
    });
});

it('refuses the same way over HTTP, with a form error and nothing deleted', function (): void {
    $this->actingAs($this->editor)
        ->delete('https://'.config('hosts.app').'/w/alpha/guests/households/'.$this->household->id)
        ->assertSessionHasErrors(['household' => __('guests.household_linked_account')]);

    expect($this->ab->inA(fn () => Household::query()->count()))->toBe(3);
});

it('still deletes a household whose people have no account, and the refusal leaves no trace there', function (): void {
    $this->ab->inA(function (): void {
        $free = Household::factory()->create(['name' => 'Famille libre']);
        Person::factory()->create(['household_id' => $free->id]);

        app(DeleteHousehold::class)($this->editor, $free->id);

        expect(Household::query()->whereKey($free->id)->exists())->toBeFalse()
            ->and(AuditEvent::query()->sole()->action)->toBe(AuditAction::HouseholdDeleted);
    });
});

it('answers not found for a household of B, and leaves B intact (A/B)', function (): void {
    $householdB = $this->ab->inB(fn () => Household::query()->firstOrFail());

    $this->actingAs($this->editor)->delete('https://'.config('hosts.app').'/w/alpha/guests/households/'.$householdB->id)->assertNotFound();
    $this->ab->assertBIntact();
});

it('does not list the people of another wedding as linked', function (): void {
    $personB = $this->ab->inB(fn () => Person::factory()->create());
    $this->ab->inB(fn () => Membership::factory()->create(['user_id' => User::factory()->create()->id, 'person_id' => $personB->id]));

    $this->ab->inA(fn () => expect(app(ListAccountLinkedPeople::class)([$personB->id]))->toBe([]));
});

/*
 * Même trou par la modification : renvoyer le foyer sans la personne liée à un compte la supprimerait en douceur, donc
 * ferait taire les grants de ses groupes. Le retrait est refusé, et le refus journalisé.
 */

function householdWithout(string ...$keptIds): array
{
    return [
        'seen_ids' => [test()->member->id, test()->friend->id],
        'name' => 'Famille Martin',
        'email' => null,
        'phone' => null,
        'members' => array_map(fn (string $id): array => ['id' => $id, 'first_name' => 'Ben', 'last_name' => 'Martin', 'kind' => 'adult', 'email' => null, 'phone' => null], array_values($keptIds)),
    ];
}

it('refuses to drop a person linked to an account from a household over HTTP, keeps the group grants and logs the refusal', function (): void {
    $this->actingAs($this->editor)
        ->put('https://'.config('hosts.app').'/w/alpha/guests/households/'.$this->household->id, householdWithout($this->friend->id))
        ->assertSessionHasErrors(['members' => __('guests.household_linked_account_removal')]);

    $this->ab->inA(function (): void {
        expect(Person::query()->where('household_id', $this->household->id)->count())->toBe(2)
            ->and(Household::query()->findOrFail($this->household->id)->name)->toBe('Famille Martin')
            ->and(app(ResolvePermissions::class)($this->account)->has(Permission::BudgetView))->toBeTrue();

        $event = AuditEvent::query()->sole();
        expect($event->action)->toBe(AuditAction::HouseholdUpdateRefused)
            ->and($event->actor_user_id)->toBe($this->editor->id)
            ->and($event->meta)->toBe(['rule' => 'linked_account']);
    });
});

it('still lets an editor drop a person without an account, and edit the linked person in place', function (): void {
    $this->actingAs($this->editor)
        ->put('https://'.config('hosts.app').'/w/alpha/guests/households/'.$this->household->id, householdWithout($this->member->id))
        ->assertSessionHasNoErrors();

    $this->ab->inA(function (): void {
        expect(Person::query()->where('household_id', $this->household->id)->pluck('id')->all())->toBe([$this->member->id])
            ->and(AuditEvent::query()->count())->toBe(0);
    });
});

it('does not touch a household of B when A tries to drop its linked person (A/B)', function (): void {
    $householdB = $this->ab->inB(fn () => Household::query()->firstOrFail());

    $this->actingAs($this->editor)
        ->put('https://'.config('hosts.app').'/w/alpha/guests/households/'.$householdB->id, householdWithout($this->friend->id))
        ->assertNotFound();
    $this->ab->assertBIntact();
});

/*
 * Tâche 55b1 (m154) : le garde « personne liée à un compte » lit `memberships` ; il est lu et le foyer écrit sous le verrou
 * d'équipe du mariage, le même que celui des écritures d'équipe (octroi, retrait de droit, retrait de membre).
 */

it('deletes and updates a household under the team advisory lock of the wedding (m154)', function (): void {
    $household = $this->ab->inA(fn () => Household::factory()->create(['name' => 'Famille Durand']));
    $loner = $this->ab->inA(fn () => Person::factory()->create(['first_name' => 'Cleo', 'household_id' => $household->id]));
    $weddingId = $this->ab->a->id;
    $seen = [];
    Household::deleting(function () use (&$seen, $weddingId): void {
        $seen[] = AdvisoryLock::isFree($weddingId, 'team');
    });
    Household::updating(function () use (&$seen, $weddingId): void {
        $seen[] = AdvisoryLock::isFree($weddingId, 'team');
    });

    $this->actingAs($this->editor)
        ->put('https://'.config('hosts.app').'/w/alpha/guests/households/'.$household->id, [
            'seen_ids' => [$loner->id],
            'name' => 'Famille Durand-Martin',
            'email' => null,
            'phone' => null,
            'members' => [['id' => $loner->id, 'first_name' => 'Cleo', 'last_name' => 'Durand', 'kind' => 'adult', 'email' => null, 'phone' => null]],
        ])->assertSessionDoesntHaveErrors();
    $this->actingAs($this->editor)
        ->delete('https://'.config('hosts.app').'/w/alpha/guests/households/'.$household->id)
        ->assertSessionDoesntHaveErrors();

    expect($seen)->toHaveCount(2)->and(array_unique($seen))->toBe([false]);
})->skip(fn (): bool => DB::connection()->getDriverName() !== 'pgsql', 'The advisory lock needs PostgreSQL (make test-pg).');
