<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Permission;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Person;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 26 : routes des groupes. `guests.edit` + limite de débit par compte et par mariage (m62), isolation A/B (S5),
 * refus de droits sans écriture mais journalisés (S9, m45).
 */

function groupsUrl(string $slug, string $path = ''): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/guests/groups'.$path;
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->ab->seed(fn (string $label) => Person::factory()->create(['first_name' => $label]));
    $this->ab->seed(fn (string $label) => Group::factory()->create(['name' => $label]));

    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    $this->people = Person::factory()->count(3)->create();
    $this->group = Group::factory()->create(['name' => 'Famille']);
    $this->ab->actAsA();
});

describe('create and add', function (): void {
    it('creates a group on the fly with the selection, in A only', function (): void {
        $this->actingAs($this->user)
            ->post(groupsUrl('alpha'), ['name' => 'Amis', 'person_ids' => [$this->people[0]->id, $this->people[1]->id]])
            ->assertRedirect('https://'.config('hosts.app').'/w/alpha/guests');

        $group = $this->ab->inA(fn () => Group::query()->where('name', 'Amis')->firstOrFail());

        expect($this->ab->inA(fn () => $group->people()->count()))->toBe(2)
            ->and($this->ab->inA(fn () => Grant::query()->where('group_id', $group->id)->count()))->toBe(0)
            ->and($this->ab->inB(fn () => Group::query()->count()))->toBe(1);
    });

    it('adds a selection to an existing group', function (): void {
        $this->actingAs($this->user)
            ->post(groupsUrl('alpha', '/'.$this->group->id.'/people'), ['person_ids' => [$this->people[2]->id]])
            ->assertRedirect();

        expect($this->ab->inA(fn () => $this->group->people()->count()))->toBe(1);
    });

    it('validates the name and the selection', function (): void {
        $this->actingAs($this->user)->post(groupsUrl('alpha'), ['name' => '', 'person_ids' => []])->assertSessionHasErrors(['name', 'person_ids']);
        $this->actingAs($this->user)->post(groupsUrl('alpha'), ['name' => 'Famille', 'person_ids' => [$this->people[0]->id]])
            ->assertSessionHasErrors(['name' => __('guests.group.name_taken')]);
    });

    it('ignores a wedding_id sent by the client', function (): void {
        $bravo = $this->ab->b;

        $this->actingAs($this->user)->post(groupsUrl('alpha'), ['name' => 'Piraté', 'wedding_id' => $bravo->id, 'person_ids' => [$this->people[0]->id]]);

        expect($this->ab->inA(fn () => Group::query()->where('name', 'Piraté')->count()))->toBe(1)
            ->and($this->ab->inB(fn () => Group::query()->where('name', 'Piraté')->count()))->toBe(0);
    });
});

describe('remove', function (): void {
    it('removes a person from a group', function (): void {
        $this->ab->inA(fn () => $this->group->people()->attach($this->people[0]->id));

        $this->actingAs($this->user)->delete(groupsUrl('alpha', '/'.$this->group->id.'/people/'.$this->people[0]->id))->assertRedirect();

        expect($this->ab->inA(fn () => $this->group->people()->count()))->toBe(0);
    });
});

describe('isolation A/B (S5)', function (): void {
    it('answers 404 to a group or a person of B, never confirms it, and leaves B intact', function (): void {
        $groupB = $this->ab->inB(fn () => Group::query()->firstOrFail());
        $personB = $this->ab->inB(fn () => Person::query()->firstOrFail());
        $this->actingAs($this->user);

        $this->post(groupsUrl('alpha', '/'.$groupB->id.'/people'), ['person_ids' => [$this->people[0]->id]])->assertNotFound();
        $this->delete(groupsUrl('alpha', '/'.$groupB->id.'/people/'.$this->people[0]->id))->assertNotFound();
        $this->post(groupsUrl('alpha', '/'.$this->group->id.'/people'), ['person_ids' => [$personB->id]])->assertSessionHasErrors('person_ids.0');
        $this->post(groupsUrl('alpha'), ['name' => 'Piraté', 'person_ids' => [$personB->id]])->assertSessionHasErrors('person_ids.0');
        $this->delete(groupsUrl('alpha', '/'.$this->group->id.'/people/'.$personB->id))->assertNotFound();

        $this->ab->assertBIntact();
        expect($this->ab->inB(fn () => $groupB->people()->count()))->toBe(0);
    });

    it('does not show the groups of B in the list of A', function (): void {
        $this->ab->attackOverHttp(fn () => $this->actingAs($this->user)->get('https://'.config('hosts.app').'/w/alpha/guests'));
    });
});

describe('permissions (S9)', function (): void {
    it('guards every group write with guests.edit and the guests-write limiter', function (): void {
        $routes = Route::getRoutes();

        foreach (['wedding.groups.store', 'wedding.groups.people.add', 'wedding.groups.people.remove', 'wedding.households.store', 'wedding.households.update', 'wedding.households.destroy'] as $name) {
            expect($routes->getByName($name)?->gatherMiddleware())->toContain('can:guests.edit')->toContain('throttle:guests-write');
        }
    });

    it('answers 403 to every group write without guests.edit', function (): void {
        Gate::define('guests.edit', fn (): bool => false);
        $this->actingAs($this->user);

        $this->post(groupsUrl('alpha'), ['name' => 'X', 'person_ids' => [$this->people[0]->id]])->assertForbidden();
        $this->post(groupsUrl('alpha', '/'.$this->group->id.'/people'), ['person_ids' => [$this->people[0]->id]])->assertForbidden();
        $this->delete(groupsUrl('alpha', '/'.$this->group->id.'/people/'.$this->people[0]->id))->assertForbidden();

        expect($this->ab->inA(fn () => Group::query()->count()))->toBe(2);
    });

    it('refuses a group that carries a right the actor does not hold: nothing written, refusal kept in the log', function (): void {
        $this->ab->inA(fn () => Grant::factory()->forGroup($this->group)->permission(Permission::BudgetView)->create());
        $coOrganizer = $this->ab->inA(function () {
            $membership = Membership::factory()->coOrganizer()->create(['person_id' => Person::factory()->create()->id]);
            Grant::factory()->forPerson(Person::query()->findOrFail($membership->person_id))->permission(Permission::TeamManage)->create();

            return $membership->user;
        });

        $this->actingAs($coOrganizer)
            ->post(groupsUrl('alpha', '/'.$this->group->id.'/people'), ['person_ids' => [$this->people[0]->id]])
            ->assertSessionHasErrors(['group' => __('guests.group.not_held')]);

        expect($this->ab->inA(fn () => $this->group->people()->count()))->toBe(0)
            ->and($this->ab->inA(fn () => AuditEvent::query()->where('action', AuditAction::GroupMemberRefused)->count()))->toBe(1);
    });

    it('refuses a grant-bearing group without team.manage over HTTP, adds and removes freely for a plain group (m64)', function (): void {
        $person = $this->ab->inA(fn () => Person::factory()->create());
        $this->ab->inA(fn () => Grant::factory()->forGroup($this->group)->permission(Permission::BudgetView)->create());
        $plain = $this->ab->inA(fn () => Group::factory()->create());
        $actor = $this->ab->inA(function () {
            $membership = Membership::factory()->coOrganizer()->create(['person_id' => Person::factory()->create()->id]);
            Grant::factory()->forPerson(Person::query()->findOrFail($membership->person_id))->permission(Permission::BudgetView)->create();

            return $membership->user;
        });

        $this->actingAs($actor)
            ->post(groupsUrl('alpha', '/'.$this->group->id.'/people'), ['person_ids' => [$person->id]])
            ->assertSessionHasErrors(['group' => __('guests.group.not_allowed')]);

        $this->actingAs($actor)
            ->post(groupsUrl('alpha', '/'.$plain->id.'/people'), ['person_ids' => [$person->id]])
            ->assertSessionHasNoErrors();

        expect($this->ab->inA(fn () => $this->group->people()->count()))->toBe(0)
            ->and($this->ab->inA(fn () => $plain->people()->count()))->toBe(1)
            ->and($this->ab->inA(fn () => AuditEvent::query()->where('action', AuditAction::GroupMemberRefused)->get()->map(fn ($e) => $e->meta)->all()))->toBe([['rule' => 'not_allowed']]);
    });

    it('refuses to add the own person of the actor', function (): void {
        $person = $this->ab->inA(fn () => Person::factory()->create());
        $actor = $this->ab->inA(fn () => Membership::factory()->create(['person_id' => $person->id])->user);

        $this->actingAs($actor)
            ->post(groupsUrl('alpha', '/'.$this->group->id.'/people'), ['person_ids' => [$person->id]])
            ->assertSessionHasErrors(['group' => __('guests.group.own_rights')]);

        expect($this->ab->inA(fn () => $this->group->people()->count()))->toBe(0);
    });
});

describe('rate limit (m62)', function (): void {
    it('throttles the writes of a household and a group together, per account and per wedding', function (): void {
        config(['guests.write_rate_limit' => 3]);
        $this->actingAs($this->user);

        foreach (range(1, 3) as $i) {
            $this->post(groupsUrl('alpha'), ['name' => "Groupe {$i}", 'person_ids' => [$this->people[0]->id]])->assertRedirect();
        }

        $this->post(groupsUrl('alpha'), ['name' => 'Trop', 'person_ids' => [$this->people[0]->id]])->assertTooManyRequests();
        $this->delete('https://'.config('hosts.app').'/w/alpha/guests/households/'.fake()->uuid())->assertTooManyRequests();

        // Un autre compte du même mariage a son propre compteur ; le même compte dans un autre mariage aussi.
        $other = $this->ab->inA(fn () => Membership::factory()->create()->user);
        $this->actingAs($other)->post(groupsUrl('alpha'), ['name' => 'Autre', 'person_ids' => [$this->people[0]->id]])->assertRedirect();

        $this->ab->inB(fn () => Membership::factory()->create(['user_id' => $this->user->id]));
        $this->actingAs($this->user)->post(groupsUrl('bravo'), ['name' => 'Chez B', 'person_ids' => [$this->ab->inB(fn () => Person::query()->firstOrFail()->id)]])->assertRedirect();
    });
});
