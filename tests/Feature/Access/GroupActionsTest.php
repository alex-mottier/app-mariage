<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Internal\PermissionResolver;
use App\Domains\Access\Public\Actions\AddPeopleToGroup;
use App\Domains\Access\Public\Actions\AddPersonToGroup;
use App\Domains\Access\Public\Actions\CreateGroup;
use App\Domains\Access\Public\Actions\RemovePersonFromGroup;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Exceptions\GroupRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 26 (S9, S5) : groupes créés à la volée, ajout en masse, retrait. Mêmes règles que l'octroi : on n'agit que
 * sur ce qu'on a, jamais sur soi-même, `guests.edit` exigé dans l'Action (m34), retrait et refus journalisés (m35, m46).
 */

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->ab->seed(fn (string $label) => Person::factory()->create(['first_name' => $label]));
    $this->ab->seed(fn (string $label) => Group::factory()->create(['name' => $label]));

    $this->actorPerson = $this->ab->inA(fn () => Person::factory()->create());
    $this->actor = User::factory()->create();
    $this->ab->inA(fn () => Membership::factory()->coOrganizer()->create(['user_id' => $this->actor->id, 'person_id' => $this->actorPerson->id]));

    $this->people = $this->ab->inA(fn () => Person::factory()->count(3)->create());
    $this->group = $this->ab->inA(fn () => Group::factory()->create(['name' => 'Famille']));
});

function refusalRules(): array
{
    return AuditEvent::query()->where('action', AuditAction::GroupMemberRefused)->get()->map(fn (AuditEvent $e) => $e->meta['rule'] ?? null)->all();
}

describe('CreateGroup', function (): void {
    it('creates a group without any grant in the current wedding', function (): void {
        $this->ab->inA(function (): void {
            $id = app(CreateGroup::class)($this->actor, '  Amis   de  la fac ');
            $group = Group::query()->findOrFail($id);

            expect($group->name)->toBe('Amis de la fac')
                ->and($group->wedding_id)->toBe($this->ab->a->id)
                ->and(Grant::query()->where('group_id', $id)->count())->toBe(0);
        });
    });

    it('refuses a name already used in the wedding, whatever the case, but not the name used in another wedding', function (): void {
        $this->ab->inA(function (): void {
            expect(fn () => app(CreateGroup::class)($this->actor, 'famille'))->toThrow(GroupRefused::class);
            // « bravo » existe seulement chez B : libre chez A.
            expect(app(CreateGroup::class)($this->actor, 'bravo'))->toBeString();
        });
    });

    it('refuses past the group limit', function (): void {
        config(['guests.max_groups' => 3]);

        $this->ab->inA(function (): void {
            app(CreateGroup::class)($this->actor, 'Un');

            expect(fn () => app(CreateGroup::class)($this->actor, 'Deux'))->toThrow(GroupRefused::class, '3 groups');
        });
    });

    it('refuses an actor without guests.edit', function (): void {
        $this->ab->inA(function (): void {
            // Un compte sans appartenance n'a aucune permission.
            $stranger = User::factory()->create();

            expect(fn () => app(CreateGroup::class)($stranger, 'Voisins'))->toThrow(GrantRefused::class)
                ->and(Group::query()->where('name', 'Voisins')->exists())->toBeFalse();
        });
    });
});

describe('AddPeopleToGroup', function (): void {
    it('adds the whole selection and audits each person added', function (): void {
        $this->ab->inA(function (): void {
            $ids = collect($this->people)->pluck('id')->all();
            app(AddPeopleToGroup::class)($this->actor, $this->group->id, $ids);
            app(AddPeopleToGroup::class)($this->actor, $this->group->id, $ids);

            expect($this->group->people()->count())->toBe(3)
                ->and(AuditEvent::query()->where('action', AuditAction::GroupMemberAdded)->count())->toBe(3);
        });
    });

    it('adds nothing when one person of the selection is refused (all or nothing)', function (): void {
        $this->ab->inA(function (): void {
            $ids = [$this->people[0]->id, $this->actorPerson->id];

            expect(fn () => app(AddPeopleToGroup::class)($this->actor, $this->group->id, $ids))->toThrow(GrantRefused::class)
                ->and($this->group->people()->count())->toBe(0)
                ->and(refusalRules())->toBe(['own_rights']);
        });
    });

    it('refuses the actor own person given in upper case, logs own_rights and writes nothing (A1)', function (): void {
        $this->ab->inA(function (): void {
            $ids = [$this->people[0]->id, strtoupper($this->actorPerson->id)];

            expect(fn () => app(AddPeopleToGroup::class)($this->actor, $this->group->id, $ids))->toThrow(GrantRefused::class)
                ->and($this->group->people()->count())->toBe(0)
                ->and(AuditEvent::query()->where('action', AuditAction::GroupMemberAdded)->count())->toBe(0)
                ->and(refusalRules())->toBe(['own_rights']);
        });
    });

    it('treats the same id in both cases as one person', function (): void {
        $this->ab->inA(function (): void {
            $id = $this->people[0]->id;

            app(AddPeopleToGroup::class)($this->actor, $this->group->id, [$id, strtoupper($id)]);

            expect($this->group->people()->count())->toBe(1);
        });
    });

    it('refuses a group carrying a grant the actor does not hold, and keeps the refusal in the log', function (): void {
        $this->ab->inA(function (): void {
            Grant::factory()->forPerson($this->actorPerson)->permission(Permission::TeamManage)->create();
            Grant::factory()->forGroup($this->group)->permission(Permission::BudgetView)->create();

            expect(fn () => app(AddPeopleToGroup::class)($this->actor, $this->group->id, [$this->people[0]->id]))->toThrow(GrantRefused::class)
                ->and($this->group->people()->count())->toBe(0)
                ->and(refusalRules())->toBe(['not_held']);
        });
    });

    it('accepts a group carrying a grant the actor holds, and the new member gets the right', function (): void {
        $this->ab->inA(function (): void {
            Grant::factory()->forPerson($this->actorPerson)->permission(Permission::TeamManage)->create();
            Grant::factory()->forGroup($this->group)->permission(Permission::MediaManage)->create();
            $member = User::factory()->create();
            Membership::factory()->coOrganizer()->create(['user_id' => $member->id, 'person_id' => $this->people[0]->id]);

            app(AddPeopleToGroup::class)($this->actor, $this->group->id, [$this->people[0]->id]);

            expect(app(ResolvePermissions::class)($member)->has(Permission::MediaManage))->toBeTrue();
        });
    });

    it('refuses a grant-bearing group to an actor with guests.edit and the right, but without team.manage (m64)', function (): void {
        $this->ab->inA(function (): void {
            Grant::factory()->forPerson($this->actorPerson)->permission(Permission::BudgetView)->create();
            Grant::factory()->forGroup($this->group)->permission(Permission::BudgetView)->create();

            expect(fn () => app(AddPeopleToGroup::class)($this->actor, $this->group->id, [$this->people[0]->id]))->toThrow(GrantRefused::class, 'not allowed')
                ->and(fn () => app(AddPersonToGroup::class)($this->actor, $this->group->id, $this->people[0]->id))->toThrow(GrantRefused::class)
                ->and($this->group->people()->count())->toBe(0)
                ->and(refusalRules())->toBe(['not_allowed', 'not_allowed']);
        });
    });

    it('lets the same actor manage a group without grant, and a grant-bearing one with team.manage (m64)', function (): void {
        $this->ab->inA(function (): void {
            $plain = Group::factory()->create();
            app(AddPeopleToGroup::class)($this->actor, $plain->id, [$this->people[0]->id]);
            expect($plain->people()->count())->toBe(1);

            Grant::factory()->forPerson($this->actorPerson)->permission(Permission::BudgetView)->create();
            Grant::factory()->forPerson($this->actorPerson)->permission(Permission::TeamManage)->create();
            app(PermissionResolver::class)->forget();
            Grant::factory()->forGroup($this->group)->permission(Permission::BudgetView)->create();
            app(AddPeopleToGroup::class)($this->actor, $this->group->id, [$this->people[1]->id]);

            expect($this->group->people()->count())->toBe(1)->and(refusalRules())->toBe([]);
        });
    });

    it('applies the team.manage rule to the removal too (m64)', function (): void {
        $this->ab->inA(function (): void {
            Grant::factory()->forPerson($this->actorPerson)->permission(Permission::BudgetView)->create();
            Grant::factory()->forGroup($this->group)->permission(Permission::BudgetView)->create();
            $this->group->people()->attach($this->people[0]->id);

            expect(fn () => app(RemovePersonFromGroup::class)($this->actor, $this->group->id, $this->people[0]->id))->toThrow(GrantRefused::class, 'not allowed')
                ->and($this->group->people()->count())->toBe(1)
                ->and(refusalRules())->toBe(['not_allowed']);

            Grant::factory()->forPerson($this->actorPerson)->permission(Permission::TeamManage)->create();
            app(PermissionResolver::class)->forget();
            app(RemovePersonFromGroup::class)($this->actor, $this->group->id, $this->people[0]->id);

            expect($this->group->people()->count())->toBe(0);
        });
    });

    it('refuses an actor who lacks guests.edit, even through the action alone (m34)', function (): void {
        $this->ab->inA(function (): void {
            $stranger = User::factory()->create();

            expect(fn () => app(AddPersonToGroup::class)($stranger, $this->group->id, $this->people[0]->id))->toThrow(GrantRefused::class)
                ->and($this->group->people()->count())->toBe(0)
                ->and(refusalRules())->toBe(['not_allowed']);
        });
    });

    it('answers not found for a group or a person of another wedding, and writes nothing there (A/B)', function (): void {
        $this->ab->attackFromA(function (TenantAB $ab): void {
            $bravoGroup = $ab->victims(Group::class)[0];
            $bravoPerson = $ab->victims(Person::class)[0];

            expect(fn () => app(AddPeopleToGroup::class)($this->actor, $bravoGroup->id, [$this->people[0]->id]))->toThrow(ModelNotFoundException::class)
                ->and(fn () => app(AddPeopleToGroup::class)($this->actor, $this->group->id, [$this->people[0]->id, $bravoPerson->id]))->toThrow(ModelNotFoundException::class);
        });

        $this->ab->inA(fn () => expect($this->group->people()->count())->toBe(0));
    });

    it('rejects an empty or oversized selection', function (): void {
        $this->ab->inA(function (): void {
            expect(fn () => app(AddPeopleToGroup::class)($this->actor, $this->group->id, []))->toThrow(InvalidArgumentException::class)
                ->and(fn () => app(AddPeopleToGroup::class)($this->actor, $this->group->id, array_map(fn (int $i) => fake()->uuid(), range(0, AddPeopleToGroup::MAX_PEOPLE))))->toThrow(InvalidArgumentException::class);
        });
    });
});

describe('RemovePersonFromGroup', function (): void {
    it('removes a person from a group, audits it, and forgets the cached permissions', function (): void {
        $this->ab->inA(function (): void {
            Grant::factory()->forPerson($this->actorPerson)->permission(Permission::TeamManage)->create();
            Grant::factory()->forGroup($this->group)->permission(Permission::MediaManage)->create();
            $member = User::factory()->create();
            Membership::factory()->coOrganizer()->create(['user_id' => $member->id, 'person_id' => $this->people[0]->id]);
            $this->group->people()->attach($this->people[0]->id);

            expect(app(ResolvePermissions::class)($member)->has(Permission::MediaManage))->toBeTrue();

            app(RemovePersonFromGroup::class)($this->actor, $this->group->id, $this->people[0]->id);

            expect($this->group->people()->count())->toBe(0)
                ->and(AuditEvent::query()->where('action', AuditAction::GroupMemberRemoved)->count())->toBe(1);
        });
    });

    it('does nothing and logs nothing for a person who is not in the group', function (): void {
        $this->ab->inA(function (): void {
            app(RemovePersonFromGroup::class)($this->actor, $this->group->id, $this->people[0]->id);

            expect(AuditEvent::query()->where('action', AuditAction::GroupMemberRemoved)->count())->toBe(0);
        });
    });

    it('refuses to remove a right the actor does not hold, and the own person, and logs the refusals (m35, m46)', function (): void {
        $this->ab->inA(function (): void {
            Grant::factory()->forPerson($this->actorPerson)->permission(Permission::TeamManage)->create();
            Grant::factory()->forGroup($this->group)->permission(Permission::BudgetView)->create();
            $this->group->people()->attach($this->people[0]->id);

            expect(fn () => app(RemovePersonFromGroup::class)($this->actor, $this->group->id, $this->people[0]->id))->toThrow(GrantRefused::class);

            $plain = Group::factory()->create();
            $plain->people()->attach($this->actorPerson->id);

            expect(fn () => app(RemovePersonFromGroup::class)($this->actor, $plain->id, $this->actorPerson->id))->toThrow(GrantRefused::class)
                ->and($this->group->people()->count())->toBe(1)
                ->and($plain->people()->count())->toBe(1)
                ->and(refusalRules())->toBe(['not_held', 'own_rights']);
        });
    });

    it('refuses an actor without guests.edit', function (): void {
        $this->ab->inA(function (): void {
            $this->group->people()->attach($this->people[0]->id);

            expect(fn () => app(RemovePersonFromGroup::class)(User::factory()->create(), $this->group->id, $this->people[0]->id))->toThrow(GrantRefused::class)
                ->and($this->group->people()->count())->toBe(1);
        });
    });

    it('cannot reach a group or a person of another wedding (A/B)', function (): void {
        $this->ab->attackFromA(function (TenantAB $ab): void {
            $bravoGroup = $ab->victims(Group::class)[0];
            $bravoPerson = $ab->victims(Person::class)[0];

            expect(fn () => app(RemovePersonFromGroup::class)($this->actor, $bravoGroup->id, $this->people[0]->id))->toThrow(ModelNotFoundException::class)
                ->and(fn () => app(RemovePersonFromGroup::class)($this->actor, $this->group->id, $bravoPerson->id))->toThrow(ModelNotFoundException::class);
        });
    });
});
