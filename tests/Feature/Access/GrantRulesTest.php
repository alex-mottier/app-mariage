<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\AddPersonToGroup;
use App\Domains\Access\Public\Actions\GrantPermission;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Route;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 20 (S9) : on n'accorde que ce qu'on a, jamais à soi-même, aussi par l'appartenance à un groupe porteur de grants.
 * Test A/B : l'acteur de A vise les personnes et groupes de B.
 */

function holdsPermission(User $user, Permission $permission): bool
{
    return app(ResolvePermissions::class)($user)->has($permission);
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->ab->seed(fn (string $label) => Person::factory()->create(['first_name' => $label]));
    $this->ab->seed(fn (string $label) => Group::factory()->create(['name' => $label]));

    // L'acteur de A : un co-organisateur (budget.view lui manque), lié à sa personne.
    $this->actorPerson = $this->ab->inA(fn () => Person::factory()->create());
    $this->actor = User::factory()->create();
    $this->ab->inA(fn () => Membership::factory()->coOrganizer()->create(['user_id' => $this->actor->id, 'person_id' => $this->actorPerson->id]));

    // Un mariés de A (tout), et la personne cible, membre de A avec le préréglage co-organisateur.
    $this->couple = User::factory()->create();
    $this->couplePerson = $this->ab->inA(fn () => Person::factory()->create());
    $this->ab->inA(fn () => Membership::factory()->create(['user_id' => $this->couple->id, 'person_id' => $this->couplePerson->id]));

    $this->targetPerson = $this->ab->inA(fn () => Person::factory()->create());
    $this->target = User::factory()->create();
    $this->ab->inA(fn () => Membership::factory()->coOrganizer()->create(['user_id' => $this->target->id, 'person_id' => $this->targetPerson->id]));
    $this->group = $this->ab->inA(fn () => Group::factory()->create());
});

describe('GrantPermission', function (): void {
    it('grants a permission the actor holds to another person', function (): void {
        $this->ab->inA(function (): void {
            expect(holdsPermission($this->target, Permission::MediaManage))->toBeTrue();
            app(GrantPermission::class)($this->couple, Permission::BudgetView, personId: $this->targetPerson->id);

            // Le résultat gardé pour la requête est oublié après l'octroi (m30).
            expect(holdsPermission($this->target, Permission::BudgetView))->toBeTrue();
        });
    });

    it('refuses to grant a permission the actor does not hold', function (): void {
        $this->ab->inA(function (): void {
            expect(fn () => app(GrantPermission::class)($this->actor, Permission::BudgetView, personId: $this->targetPerson->id))
                ->toThrow(GrantRefused::class)
                ->and(holdsPermission($this->target, Permission::BudgetView))->toBeFalse()
                ->and(Grant::query()->count())->toBe(0);
        });
    });

    it('refuses an actor without team.manage, even for a permission he holds (m34)', function (): void {
        $this->ab->inA(function (): void {
            expect(fn () => app(GrantPermission::class)($this->actor, Permission::MediaManage, personId: $this->targetPerson->id))
                ->toThrow(GrantRefused::class, 'not allowed')
                ->and(Grant::query()->count())->toBe(0);
        });
    });

    it('with team.manage, still refuses a permission the actor does not hold (not_held)', function (): void {
        $this->ab->inA(function (): void {
            Grant::factory()->forPerson($this->actorPerson)->permission(Permission::TeamManage)->create();

            expect(fn () => app(GrantPermission::class)($this->actor, Permission::BudgetView, personId: $this->targetPerson->id))
                ->toThrow(GrantRefused::class, 'only grant');

            expect(AuditEvent::query()->sole()->meta)->toBe(['rule' => 'not_held', 'permission' => 'budget.view']);
        });
    });

    it('refuses the sensitive permissions a co-organizer preset never carries', function (): void {
        $this->ab->inA(function (): void {
            foreach ([Permission::GuestsHealthView, Permission::SitePublish, Permission::TeamManage, Permission::WeddingExport] as $sensitive) {
                expect(fn () => app(GrantPermission::class)($this->actor, $sensitive, personId: $this->targetPerson->id))
                    ->toThrow(GrantRefused::class);
            }
        });
    });

    it('counts permissions held through a grant of the actor person or of his groups', function (): void {
        $this->ab->inA(function (): void {
            Grant::factory()->forPerson($this->actorPerson)->permission(Permission::BudgetView)->create();
            Grant::factory()->forPerson($this->actorPerson)->permission(Permission::TeamManage)->create();
            app(GrantPermission::class)($this->actor, Permission::BudgetView, personId: $this->targetPerson->id);

            expect(holdsPermission($this->target, Permission::BudgetView))->toBeTrue();
        });
    });

    it('refuses to change the own grants: own person, or a group the actor belongs to', function (): void {
        $this->ab->inA(function (): void {
            $this->group->people()->attach($this->actorPerson->id);

            expect(fn () => app(GrantPermission::class)($this->actor, Permission::GuestsView, personId: $this->actorPerson->id))
                ->toThrow(GrantRefused::class)
                ->and(fn () => app(GrantPermission::class)($this->couple, Permission::GuestsView, personId: $this->couplePerson->id))
                ->toThrow(GrantRefused::class, 'own permissions')
                ->and(fn () => app(GrantPermission::class)($this->actor, Permission::GuestsView, groupId: $this->group->id))
                ->toThrow(GrantRefused::class)
                ->and(Grant::query()->count())->toBe(0);
        });
    });

    it('is idempotent and refuses a call with no subject or two', function (): void {
        $this->ab->inA(function (): void {
            app(GrantPermission::class)($this->couple, Permission::BudgetView, personId: $this->targetPerson->id);
            app(GrantPermission::class)($this->couple, Permission::BudgetView, personId: $this->targetPerson->id);

            expect(Grant::query()->count())->toBe(1)
                ->and(fn () => app(GrantPermission::class)($this->couple, Permission::BudgetView))->toThrow(InvalidArgumentException::class)
                ->and(fn () => app(GrantPermission::class)($this->couple, Permission::BudgetView, 'a', 'b'))->toThrow(InvalidArgumentException::class);
        });
    });

    it('gives an account without membership nothing to grant, and is not opened by is_platform_admin', function (): void {
        $this->ab->inA(function (): void {
            foreach ([User::factory()->create(), User::factory()->platformAdmin()->create()] as $outsider) {
                expect(fn () => app(GrantPermission::class)($outsider, Permission::GuestsView, personId: $this->targetPerson->id))
                    ->toThrow(GrantRefused::class);
            }
        });
    });

    it('cannot reach a person or a group of another wedding (A/B)', function (): void {
        $this->ab->assertBlocked(function (TenantAB $ab): void {
            [$personOfB, $groupOfB] = $ab->victims();
            app(GrantPermission::class)($this->couple, Permission::BudgetView, personId: $personOfB->getKey());
        }, ModelNotFoundException::class);

        $this->ab->assertBlocked(function (TenantAB $ab): void {
            [, $groupOfB] = $ab->victims();
            app(GrantPermission::class)($this->couple, Permission::BudgetView, groupId: $groupOfB->getKey());
        }, ModelNotFoundException::class);
    });
});

describe('AddPersonToGroup (a group carrying grants is a grant)', function (): void {
    it('adds a person to a group whose permissions the actor holds, and the person gains them', function (): void {
        $this->ab->inA(function (): void {
            Grant::factory()->forPerson($this->actorPerson)->permission(Permission::TeamManage)->create();
            Grant::factory()->forGroup($this->group)->permission(Permission::GuestsView)->create();

            app(AddPersonToGroup::class)($this->actor, $this->group->id, $this->targetPerson->id);

            expect($this->group->people()->whereKey($this->targetPerson->id)->exists())->toBeTrue();
        });
    });

    it('refuses a group that carries a permission the actor does not hold, and leaves the group unchanged', function (): void {
        $this->ab->inA(function (): void {
            Grant::factory()->forPerson($this->actorPerson)->permission(Permission::TeamManage)->create();
            Grant::factory()->forGroup($this->group)->permission(Permission::BudgetView)->create();

            expect(fn () => app(AddPersonToGroup::class)($this->actor, $this->group->id, $this->targetPerson->id))
                ->toThrow(GrantRefused::class)
                ->and($this->group->people()->count())->toBe(0);

            // Les Mariés ont la permission : l'ajout passe, et la personne a le droit (résolveur oublié, m30).
            expect(holdsPermission($this->target, Permission::BudgetView))->toBeFalse();
            app(AddPersonToGroup::class)($this->couple, $this->group->id, $this->targetPerson->id);
            expect(holdsPermission($this->target, Permission::BudgetView))->toBeTrue();
        });
    });

    it('refuses that the actor adds himself, even to a group without grants', function (): void {
        $this->ab->inA(function (): void {
            expect(fn () => app(AddPersonToGroup::class)($this->actor, $this->group->id, $this->actorPerson->id))
                ->toThrow(GrantRefused::class)
                ->and($this->group->people()->count())->toBe(0);
        });
    });

    it('cannot reach a person or a group of another wedding (A/B)', function (): void {
        $this->ab->assertBlocked(function (TenantAB $ab): void {
            [$personOfB] = $ab->victims();
            app(AddPersonToGroup::class)($this->couple, $this->group->id, $personOfB->getKey());
        }, ModelNotFoundException::class);

        $this->ab->assertBlocked(function (TenantAB $ab): void {
            [, $groupOfB] = $ab->victims();
            app(AddPersonToGroup::class)($this->couple, $groupOfB->getKey(), $this->targetPerson->id);
        }, ModelNotFoundException::class);
    });
});

describe('route policies (can:<permission>)', function (): void {
    beforeEach(function (): void {
        Route::middleware(['web', 'auth', 'verified', 'wedding.context', 'can:budget.view'])
            ->get('w/{wedding}/probe-budget', fn () => 'budget-only')
            ->name('probe.budget');
    });

    function grantProbeUrl(string $slug): string
    {
        return 'https://'.config('hosts.app').'/w/'.$slug.'/probe-budget';
    }

    it('lets a member who holds the permission in, refuses one who lacks it (403), hides the wedding from others (404)', function (): void {
        $this->actingAs($this->couple)->get(grantProbeUrl('alpha'))->assertOk()->assertSee('budget-only');
        $this->actingAs($this->actor)->get(grantProbeUrl('alpha'))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(grantProbeUrl('alpha'))->assertNotFound();
        $this->actingAs(User::factory()->platformAdmin()->create())->get(grantProbeUrl('alpha'))->assertNotFound();
    });

    it('refuses a member of B on A, even holding every permission in B (A/B)', function (): void {
        $memberOfB = User::factory()->create();
        $this->ab->inB(fn () => Membership::factory()->create(['user_id' => $memberOfB->id]));

        $this->ab->attackOverHttp(fn () => $this->actingAs($memberOfB)->get(grantProbeUrl('alpha')), expectedStatus: 404);
        $this->actingAs($memberOfB)->get(grantProbeUrl('bravo'))->assertOk();
    });

    it('ignores a grant from another wedding: the permission is per wedding', function (): void {
        $this->ab->inB(function (): void {
            $person = Person::factory()->create();
            Membership::factory()->coOrganizer()->create(['user_id' => $this->actor->id, 'person_id' => $person->id]);
            Grant::factory()->forPerson($person)->permission(Permission::BudgetView)->create();
        });

        $this->actingAs($this->actor)->get(grantProbeUrl('alpha'))->assertForbidden();
        $this->actingAs($this->actor)->get(grantProbeUrl('bravo'))->assertOk();
    });
});
