<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\AddPeopleToGroup;
use App\Domains\Access\Public\Actions\CreateGroup;
use App\Domains\Access\Public\Actions\CreateGroupWithPeople;
use App\Domains\Access\Public\Actions\GrantPermission;
use App\Domains\Access\Public\Actions\RevokePermission;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Exceptions\GroupRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 55a (S9) : retrait de droits encadré, refus journalisés après l'annulation de la transaction, verrou du groupe,
 * création d'un groupe sans reste, index unique des noms, limite de débit. Test A/B : l'acteur de A vise B.
 */

function heldBy(User $user, Permission $permission): bool
{
    return app(ResolvePermissions::class)($user)->has($permission);
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->ab->seed(fn (string $label) => Person::factory()->create(['first_name' => $label]));
    $this->ab->seed(fn (string $label) => Group::factory()->create(['name' => $label]));

    // Les mariés de A (un seul compte `Couple`), un co-organisateur qui gère l'équipe (grant `team.manage`), une cible.
    $this->couplePerson = $this->ab->inA(fn () => Person::factory()->create());
    $this->couple = User::factory()->create();
    $this->ab->inA(fn () => Membership::factory()->create(['user_id' => $this->couple->id, 'person_id' => $this->couplePerson->id]));

    $this->managerPerson = $this->ab->inA(fn () => Person::factory()->create());
    $this->manager = User::factory()->create();
    $this->ab->inA(function (): void {
        Membership::factory()->coOrganizer()->create(['user_id' => $this->manager->id, 'person_id' => $this->managerPerson->id]);
        Grant::factory()->forPerson($this->managerPerson)->permission(Permission::TeamManage)->create();
    });

    $this->targetPerson = $this->ab->inA(fn () => Person::factory()->create());
    $this->target = User::factory()->create();
    $this->ab->inA(fn () => Membership::factory()->coOrganizer()->create(['user_id' => $this->target->id, 'person_id' => $this->targetPerson->id]));
    $this->group = $this->ab->inA(fn () => Group::factory()->create(['name' => 'Team']));
});

describe('RevokePermission', function (): void {
    it('removes a grant the actor holds from a person, audits it and forgets the cached permissions', function (): void {
        $this->ab->inA(function (): void {
            Grant::factory()->forPerson($this->targetPerson)->permission(Permission::GuestsHealthView)->create();
            expect(heldBy($this->target, Permission::GuestsHealthView))->toBeTrue();

            app(RevokePermission::class)($this->couple, Permission::GuestsHealthView, personId: $this->targetPerson->id);

            expect(heldBy($this->target, Permission::GuestsHealthView))->toBeFalse()
                ->and(Grant::query()->where('person_id', $this->targetPerson->id)->count())->toBe(0);

            $event = AuditEvent::query()->sole();
            expect($event->action)->toBe(AuditAction::GrantRemoved)
                ->and($event->actor_user_id)->toBe($this->couple->id)
                ->and($event->meta)->toBe(['permission' => 'guests.health.view']);
        });
    });

    it('removes a grant from a group, and its members lose the right', function (): void {
        $this->ab->inA(function (): void {
            $this->group->people()->attach($this->targetPerson->id);
            Grant::factory()->forGroup($this->group)->permission(Permission::BudgetView)->create();
            expect(heldBy($this->target, Permission::BudgetView))->toBeTrue();

            app(RevokePermission::class)($this->couple, Permission::BudgetView, groupId: $this->group->id);

            expect(heldBy($this->target, Permission::BudgetView))->toBeFalse()
                ->and(AuditEvent::query()->sole()->action)->toBe(AuditAction::GrantRemoved);
        });
    });

    it('does nothing and logs nothing for a grant that does not exist, and never touches the preset', function (): void {
        $this->ab->inA(function (): void {
            app(RevokePermission::class)($this->couple, Permission::BudgetView, personId: $this->targetPerson->id);
            app(RevokePermission::class)($this->couple, Permission::GuestsEdit, personId: $this->targetPerson->id);

            expect(AuditEvent::query()->count())->toBe(0)
                ->and(heldBy($this->target, Permission::GuestsEdit))->toBeTrue();
        });
    });

    it('refuses an actor without team.manage, even for a grant he holds (m34)', function (): void {
        $this->ab->inA(function (): void {
            $coOrganizer = User::factory()->create();
            Membership::factory()->coOrganizer()->create(['user_id' => $coOrganizer->id, 'person_id' => Person::factory()->create()->id]);
            Grant::factory()->forPerson($this->targetPerson)->permission(Permission::MediaManage)->create();

            expect(fn () => app(RevokePermission::class)($coOrganizer, Permission::MediaManage, personId: $this->targetPerson->id))
                ->toThrow(GrantRefused::class, 'not allowed')
                ->and(Grant::query()->where('person_id', $this->targetPerson->id)->count())->toBe(1)
                ->and(AuditEvent::query()->sole()->meta)->toBe(['rule' => 'not_allowed', 'permission' => 'media.manage']);
        });
    });

    it('refuses to remove what the actor does not hold (not_held)', function (): void {
        $this->ab->inA(function (): void {
            Grant::factory()->forPerson($this->targetPerson)->permission(Permission::BudgetView)->create();

            expect(fn () => app(RevokePermission::class)($this->manager, Permission::BudgetView, personId: $this->targetPerson->id))
                ->toThrow(GrantRefused::class, 'only grant')
                ->and(Grant::query()->where('person_id', $this->targetPerson->id)->count())->toBe(1)
                ->and(AuditEvent::query()->sole()->meta)->toBe(['rule' => 'not_held', 'permission' => 'budget.view']);
        });
    });

    it('refuses to change the own grants: own person, or a group the actor belongs to', function (): void {
        $this->ab->inA(function (): void {
            $this->group->people()->attach($this->managerPerson->id);
            Grant::factory()->forGroup($this->group)->permission(Permission::MediaManage)->create();

            expect(fn () => app(RevokePermission::class)($this->manager, Permission::TeamManage, personId: $this->managerPerson->id))
                ->toThrow(GrantRefused::class, 'own permissions')
                ->and(fn () => app(RevokePermission::class)($this->manager, Permission::MediaManage, groupId: $this->group->id))
                ->toThrow(GrantRefused::class, 'own permissions')
                ->and(Grant::query()->count())->toBe(2)
                ->and(AuditEvent::query()->count())->toBe(2)
                ->and(AuditEvent::query()->pluck('action')->unique()->all())->toBe([AuditAction::GrantRefused]);
        });
    });

    it('never touches the direct grants of the last spouse, and logs the refusal', function (): void {
        $this->ab->inA(function (): void {
            Grant::factory()->forPerson($this->couplePerson)->permission(Permission::MediaManage)->create();

            expect(fn () => app(RevokePermission::class)($this->manager, Permission::MediaManage, personId: $this->couplePerson->id))
                ->toThrow(GrantRefused::class, 'last spouse')
                ->and(Grant::query()->where('person_id', $this->couplePerson->id)->count())->toBe(1)
                ->and(AuditEvent::query()->sole()->meta)->toBe(['rule' => 'last_couple', 'permission' => 'media.manage']);
        });
    });

    it('lets a manager remove a grant from a group that contains the last spouse (the Couple preset carries everything anyway)', function (): void {
        $this->ab->inA(function (): void {
            $this->group->people()->attach($this->couplePerson->id);
            Grant::factory()->forGroup($this->group)->permission(Permission::MediaManage)->create();

            app(RevokePermission::class)($this->manager, Permission::MediaManage, groupId: $this->group->id);

            expect(Grant::query()->where('group_id', $this->group->id)->count())->toBe(0)
                ->and(AuditEvent::query()->sole()->action)->toBe(AuditAction::GrantRemoved);
        });
    });

    it('lets a spouse go when another spouse account remains', function (): void {
        $this->ab->inA(function (): void {
            Membership::factory()->create(['user_id' => User::factory()->create()->id, 'person_id' => Person::factory()->create()->id]);
            Grant::factory()->forPerson($this->couplePerson)->permission(Permission::MediaManage)->create();

            app(RevokePermission::class)($this->manager, Permission::MediaManage, personId: $this->couplePerson->id);

            expect(Grant::query()->where('person_id', $this->couplePerson->id)->count())->toBe(0);
        });
    });

    it('is not opened by is_platform_admin, and needs exactly one subject', function (): void {
        $this->ab->inA(function (): void {
            expect(fn () => app(RevokePermission::class)(User::factory()->platformAdmin()->create(), Permission::GuestsView, personId: $this->targetPerson->id))
                ->toThrow(GrantRefused::class)
                ->and(fn () => app(RevokePermission::class)($this->couple, Permission::GuestsView))->toThrow(InvalidArgumentException::class)
                ->and(fn () => app(RevokePermission::class)($this->couple, Permission::GuestsView, 'a', 'b'))->toThrow(InvalidArgumentException::class);
        });
    });

    it('cannot reach a person or a group of another wedding (A/B)', function (): void {
        $this->ab->assertBlocked(function (TenantAB $ab): void {
            [$personOfB] = $ab->victims();
            app(RevokePermission::class)($this->couple, Permission::BudgetView, personId: $personOfB->getKey());
        }, ModelNotFoundException::class);

        $this->ab->assertBlocked(function (TenantAB $ab): void {
            [, $groupOfB] = $ab->victims();
            app(RevokePermission::class)($this->couple, Permission::BudgetView, groupId: $groupOfB->getKey());
        }, ModelNotFoundException::class);
    });
});

describe('refusals are logged after the rollback (m45, m63)', function (): void {
    it('writes the refusal of every Action outside the transaction that was rolled back', function (): void {
        // Le test tourne dans une transaction : les écritures de l'Action sont un niveau plus bas, le refus au niveau du test.
        $levels = [];
        Event::listen('eloquent.creating: '.AuditEvent::class, function () use (&$levels): void {
            $levels[] = DB::transactionLevel();
        });
        $base = DB::transactionLevel();

        $this->ab->inA(function () use (&$levels, $base): void {
            Grant::factory()->forGroup($this->group)->permission(Permission::BudgetView)->create();

            // Refus de l'octroi (budget.view que le gestionnaire n'a pas) puis du retrait.
            expect(fn () => app(GrantPermission::class)($this->manager, Permission::BudgetView, personId: $this->targetPerson->id))->toThrow(GrantRefused::class)
                ->and(fn () => app(RevokePermission::class)($this->manager, Permission::BudgetView, groupId: $this->group->id))->toThrow(GrantRefused::class);

            // Refus de l'ajout à un groupe : le gestionnaire n'a pas budget.view, que le groupe porte.
            expect(fn () => app(AddPeopleToGroup::class)($this->manager, $this->group->id, [$this->targetPerson->id]))->toThrow(GrantRefused::class);

            // Un octroi réussi s'écrit dans la transaction (un niveau de plus).
            app(GrantPermission::class)($this->couple, Permission::BudgetView, personId: $this->targetPerson->id);

            expect($levels)->toBe([$base, $base, $base, $base + 1]);
        });

        $this->ab->inA(fn () => expect(AuditEvent::query()->where('action', AuditAction::GrantRefused)->count())->toBe(2)
            ->and(AuditEvent::query()->where('action', AuditAction::GroupMemberRefused)->count())->toBe(1));
    });

    it('re-reads the group, then its grants, inside the transaction that writes (lock before check)', function (): void {
        $this->ab->inA(function (): void {
            Grant::factory()->forGroup($this->group)->permission(Permission::MediaManage)->create();
            $statements = [];
            DB::listen(function ($query) use (&$statements): void {
                $statements[] = strtolower($query->sql);
            });

            app(AddPeopleToGroup::class)($this->manager, $this->group->id, [$this->targetPerson->id]);

            $grantsRead = array_key_first(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'from "grants"') && str_contains($sql, '"group_id"')));
            $begin = array_key_first(array_filter($statements, fn (string $sql): bool => str_starts_with($sql, 'savepoint') || str_starts_with($sql, 'begin')));
            $groupReads = array_keys(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'from "groups"') && true));
            $lockRead = max(array_filter($groupReads, fn (int $key): bool => $key < $grantsRead));
            $insert = array_key_first(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'insert into "group_person"')));

            expect($begin)->toBeLessThan($lockRead)->and($lockRead)->toBeLessThan($grantsRead)->and($grantsRead)->toBeLessThan($insert);

            if (DB::connection()->getDriverName() === 'pgsql') {
                expect(implode("\n", $statements))->toContain('for update');
            }
        });
    });
});

describe('CreateGroupWithPeople (m127)', function (): void {
    it('creates the group and adds the selection in one operation', function (): void {
        $this->ab->inA(function (): void {
            $id = app(CreateGroupWithPeople::class)($this->manager, 'Cousins', [$this->targetPerson->id]);

            expect(Group::query()->findOrFail($id)->people()->pluck('people.id')->all())->toBe([$this->targetPerson->id]);
        });

        expect($this->ab->inB(fn () => Group::query()->count()))->toBe(1);
    });

    it('leaves no empty group behind when the actor adds himself, and logs own_rights', function (): void {
        $this->ab->inA(function (): void {
            $before = Group::query()->count();

            expect(fn () => app(CreateGroupWithPeople::class)($this->manager, 'Moi', [$this->managerPerson->id]))->toThrow(GrantRefused::class, 'own permissions')
                ->and(Group::query()->count())->toBe($before)
                ->and(Group::query()->where('name', 'Moi')->exists())->toBeFalse()
                ->and(AuditEvent::query()->sole()->meta)->toBe(['rule' => 'own_rights']);
        });
    });

    it('creates nothing and logs not_allowed for an actor without guests.edit, whatever the Action used', function (): void {
        $this->ab->inA(function (): void {
            $outsider = User::factory()->create();
            $before = Group::query()->count();

            expect(fn () => app(CreateGroupWithPeople::class)($outsider, 'Piraté', [$this->targetPerson->id]))->toThrow(GrantRefused::class)
                ->and(fn () => app(CreateGroup::class)($outsider, 'Piraté'))->toThrow(GrantRefused::class)
                ->and(Group::query()->count())->toBe($before)
                ->and(AuditEvent::query()->pluck('meta')->unique()->all())->toBe([['rule' => 'not_allowed']])
                ->and(AuditEvent::query()->count())->toBe(2);
        });
    });

    it('creates nothing when a person of the selection is unknown or the selection empty', function (): void {
        $this->ab->inA(function (): void {
            $before = Group::query()->count();

            expect(fn () => app(CreateGroupWithPeople::class)($this->manager, 'Fantômes', [(string) Str::uuid()]))->toThrow(ModelNotFoundException::class)
                ->and(fn () => app(CreateGroupWithPeople::class)($this->manager, 'Vide', []))->toThrow(InvalidArgumentException::class)
                ->and(Group::query()->count())->toBe($before);
        });
    });

    it('cannot add a person of another wedding (A/B)', function (): void {
        $this->ab->assertBlocked(function (TenantAB $ab): void {
            [$personOfB] = $ab->victims();
            app(CreateGroupWithPeople::class)($this->manager, 'Piraté', [$personOfB->getKey()]);
        }, ModelNotFoundException::class);
    });
});

describe('group names (m65)', function (): void {
    it('is unique per wedding whatever the case, in the database too', function (): void {
        // Contourne le contrôle de l'Action : l'index unique est le dernier filet contre deux requêtes simultanées.
        $this->ab->inA(function (): void {
            expect(fn () => Group::factory()->create(['name' => 'TEAM']))->toThrow(UniqueConstraintViolationException::class);
        });
    });

    it('allows the same name in two weddings', function (): void {
        $this->ab->inB(fn () => Group::factory()->create(['name' => 'Team']));

        expect($this->ab->inB(fn () => Group::query()->where('name', 'Team')->count()))->toBe(1);
    });

    it('refuses a name taken with another case through the Action', function (): void {
        $this->ab->inA(function (): void {
            expect(fn () => app(CreateGroup::class)($this->manager, 'team'))->toThrow(GroupRefused::class)
                ->and(Group::query()->where('name', 'Team')->count())->toBe(1);
        });
    });
});

describe('write limiter on the team routes (m45)', function (): void {
    beforeEach(function (): void {
        config()->set('guests.team_write_rate_limit', 2);
        Route::middleware(['web', 'auth', 'verified', 'wedding.context', 'throttle:team-write'])
            ->post('w/{wedding}/probe-team', function (Request $request): string {
                $user = $request->user();

                try {
                    app(GrantPermission::class)($user instanceof User ? $user : abort(401), Permission::BudgetView, personId: (string) $request->input('person'));
                } catch (ModelNotFoundException) {
                    abort(404);
                }

                return 'granted';
            })
            ->name('probe.team');
    });

    function teamProbeUrl(string $slug): string
    {
        return 'https://'.config('hosts.app').'/w/'.$slug.'/probe-team';
    }

    it('answers 429 after the limit, per account and per wedding, and every refusal stays one audit line', function (): void {
        $coOrganizer = User::factory()->create();
        $this->ab->inA(fn () => Membership::factory()->coOrganizer()->create(['user_id' => $coOrganizer->id, 'person_id' => Person::factory()->create()->id]));

        $this->actingAs($coOrganizer);
        $this->post(teamProbeUrl('alpha'), ['person' => $this->targetPerson->id])->assertForbidden();
        $this->post(teamProbeUrl('alpha'), ['person' => $this->targetPerson->id])->assertForbidden();
        $this->post(teamProbeUrl('alpha'), ['person' => $this->targetPerson->id])->assertStatus(429);

        expect($this->ab->inA(fn () => AuditEvent::query()->where('action', AuditAction::GrantRefused)->count()))->toBe(2);

        // Un autre compte du même mariage a son propre compteur.
        $this->actingAs($this->couple)->post(teamProbeUrl('alpha'), ['person' => $this->targetPerson->id])->assertOk();
    });

    it('refuses with 403 a co-organizer without team.manage, and writes no grant (m34)', function (): void {
        $this->actingAs($this->target)->post(teamProbeUrl('alpha'), ['person' => $this->managerPerson->id])->assertForbidden();

        expect($this->ab->inA(fn () => Grant::query()->where('permission', 'budget.view')->count()))->toBe(0);
    });

    it('cannot grant to a person of B over HTTP (A/B)', function (): void {
        $this->actingAs($this->couple);
        $this->ab->attackOverHttp(fn () => $this->post(teamProbeUrl('alpha'), ['person' => $this->ab->inB(fn () => Person::query()->firstOrFail())->id]), expectedStatus: 404);
    });
});
