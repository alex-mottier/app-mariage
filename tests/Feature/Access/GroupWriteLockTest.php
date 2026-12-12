<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\AddPersonToGroup;
use App\Domains\Access\Public\Actions\RemoveMember;
use App\Domains\Access\Public\Actions\RemovePersonFromGroup;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy\AdvisoryLock;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 55b2a (S9, m190) : ajouter ou retirer quelqu'un d'un groupe prend le verrou d'équipe du mariage (celui de
 * `GrantPermission`, `RevokePermission` et `RemoveMember`). Sans lui, deux gestionnaires pouvaient se retirer mutuellement
 * leurs droits, l'un par l'équipe, l'autre par un groupe qui porte `team.manage`.
 */

/**
 * @return array{User, Person, Membership}
 */
function groupLockManager(object $test): array
{
    $user = User::factory()->create();
    $person = $test->ab->inA(fn () => Person::factory()->create());
    $membership = $test->ab->inA(function () use ($user, $person): Membership {
        $membership = Membership::factory()->coOrganizer()->create(['user_id' => $user->id, 'person_id' => $person->id]);
        Grant::factory()->forPerson($person)->permission(Permission::GuestsEdit)->create();

        return $membership;
    });

    return [$user, $person, $membership];
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    [$this->alice, $this->alicePerson, $this->aliceMembership] = groupLockManager($this);
    [$this->bob, $this->bobPerson, $this->bobMembership] = groupLockManager($this);

    // « Équipe » porte `team.manage` ; Alice y est seulement par ce groupe, Bob l'a en direct.
    $this->group = $this->ab->inA(function (): Group {
        $group = Group::factory()->create(['name' => 'Equipe']);
        Grant::factory()->forGroup($group)->permission(Permission::TeamManage)->create();
        $group->people()->attach($this->alicePerson->id);
        Grant::factory()->forPerson($this->bobPerson)->permission(Permission::TeamManage)->create();

        return $group;
    });
});

describe('group writes and team writes exclude each other (m190)', function (): void {
    it('lets only one of two managers cut the other: Bob leaves Alice out of the group, then Alice cannot remove Bob', function (): void {
        $this->ab->inA(function (): void {
            app(RemovePersonFromGroup::class)($this->bob, $this->group->id, $this->alicePerson->id);

            // Alice a perdu `team.manage` avec le groupe : la porte la refuse, sous le verrou, avec ses droits relus.
            expect(fn () => app(RemoveMember::class)($this->alice, $this->bobMembership->id))->toThrow(GrantRefused::class, 'not allowed')
                ->and(Membership::query()->whereKey($this->bobMembership->id)->exists())->toBeTrue()
                ->and(app(ResolvePermissions::class)($this->bob)->has(Permission::TeamManage))->toBeTrue();
        });
    });

    it('lets only one of two managers cut the other: Alice removes Bob, then Bob cannot take Alice out of the group', function (): void {
        $this->ab->inA(function (): void {
            // Alice porte `team.manage` par le groupe, et Bob a tous les droits d'Alice : le retrait passe.
            app(RemoveMember::class)($this->alice, $this->bobMembership->id);

            expect(fn () => app(RemovePersonFromGroup::class)($this->bob, $this->group->id, $this->alicePerson->id))
                ->toThrow(GrantRefused::class, 'not allowed')
                ->and($this->group->people()->whereKey($this->alicePerson->id)->exists())->toBeTrue();
        });
    });

    it('takes the team lock of the wedding in the group writes', function (): void {
        $weddingId = $this->ab->a->id;
        $seen = [];
        $probe = function () use (&$seen, $weddingId): void {
            $seen[] = AdvisoryLock::isFree($weddingId, 'team');
        };

        // Les écritures du pivot ne déclenchent pas d'événement de modèle : on observe les grants du groupe, que le garde relit
        // sous verrou (le groupe porte `team.manage`).
        Grant::retrieved($probe);

        $this->ab->inA(function (): void {
            app(AddPersonToGroup::class)($this->bob, $this->group->id, $this->alicePerson->id);
            app(RemovePersonFromGroup::class)($this->bob, $this->group->id, $this->alicePerson->id);
        });

        // Add then remove: the guard reads the group grants under the lock each time.
        expect($seen)->not->toBeEmpty()->and(array_unique($seen))->toBe([false]);
    })->skip(fn (): bool => DB::connection()->getDriverName() !== 'pgsql', 'The advisory lock needs PostgreSQL (make test-pg).');
});

describe('isolation A/B', function (): void {
    it('does not let a manager of A touch a group of B', function (): void {
        $groupB = $this->ab->inB(fn () => Group::factory()->create(['name' => 'Equipe B']));

        $this->ab->inA(function () use ($groupB): void {
            expect(fn () => app(RemovePersonFromGroup::class)($this->bob, $groupB->id, $this->alicePerson->id))
                ->toThrow(ModelNotFoundException::class);
        });
    });
});
