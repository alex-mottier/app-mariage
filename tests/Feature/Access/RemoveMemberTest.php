<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\GrantPermission;
use App\Domains\Access\Public\Actions\RemoveMember;
use App\Domains\Access\Public\Actions\RevokePermission;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\CanAccessWedding;
use App\Domains\Access\Public\Queries\ListTeamMembers;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy\AdvisoryLock;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 55b1 (S9, m150) : retrait d'un membre de l'équipe, et sérialisation par mariage des écritures d'équipe. Test A/B :
 * un gestionnaire de A vise une appartenance de B.
 */

function makeMember(object $test, bool $manager = false, bool $couple = false): array
{
    $user = User::factory()->create();
    $person = $test->ab->inA(fn () => Person::factory()->create());
    $membership = $test->ab->inA(function () use ($user, $person, $manager, $couple): Membership {
        $factory = Membership::factory();
        $membership = $couple
            ? $factory->create(['user_id' => $user->id, 'person_id' => $person->id])
            : $factory->coOrganizer()->create(['user_id' => $user->id, 'person_id' => $person->id]);

        if ($manager) {
            Grant::factory()->forPerson($person)->permission(Permission::TeamManage)->create();
        }

        return $membership;
    });

    return [$user, $person, $membership];
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    [$this->couple, $this->couplePerson, $this->coupleMembership] = makeMember($this, couple: true);
    [$this->manager, $this->managerPerson, $this->managerMembership] = makeMember($this, manager: true);
    [$this->target, $this->targetPerson, $this->targetMembership] = makeMember($this);
    $this->ab->inA(fn () => Grant::factory()->forPerson($this->targetPerson)->permission(Permission::GuestsHealthView)->create());

    $this->userB = User::factory()->create();
    $this->membershipB = $this->ab->inB(fn () => Membership::factory()->coOrganizer()->create(['user_id' => $this->userB->id]));
});

describe('RemoveMember', function (): void {
    it('removes the membership and the direct grants of the person, audits it, and cuts the access', function (): void {
        $this->ab->inA(function (): void {
            expect(app(CanAccessWedding::class)($this->target, $this->ab->a))->toBeTrue();

            app(RemoveMember::class)($this->couple, $this->targetMembership->id);

            expect(Membership::query()->whereKey($this->targetMembership->id)->exists())->toBeFalse()
                ->and(Grant::query()->where('person_id', $this->targetPerson->id)->count())->toBe(0)
                ->and(Person::query()->whereKey($this->targetPerson->id)->exists())->toBeTrue()
                ->and(app(ResolvePermissions::class)($this->target)->all())->toBe([])
                ->and(app(CanAccessWedding::class)($this->target, $this->ab->a))->toBeFalse();

            $event = AuditEvent::query()->sole();
            expect($event->action)->toBe(AuditAction::MemberRemoved)
                ->and($event->actor_user_id)->toBe($this->couple->id)
                ->and($event->subject_id)->toBe($this->targetMembership->id)
                ->and($event->meta)->toBe([]);
        });
    });

    it('answers 404 to the removed account on its next request, with a session already open', function (): void {
        $this->actingAs($this->target)->get('https://'.config('hosts.app').'/w/alpha')->assertOk();

        $this->ab->inA(fn () => app(RemoveMember::class)($this->couple, $this->targetMembership->id));

        $this->actingAs($this->target)->get('https://'.config('hosts.app').'/w/alpha')->assertNotFound();
    });

    it('keeps the account in its other weddings', function (): void {
        $this->ab->inB(fn () => Membership::factory()->coOrganizer()->create(['user_id' => $this->target->id]));

        $this->ab->inA(fn () => app(RemoveMember::class)($this->couple, $this->targetMembership->id));

        expect($this->ab->inB(fn () => app(CanAccessWedding::class)($this->target, $this->ab->b)))->toBeTrue();
    });

    it('refuses to remove the last spouse, audited by rule only', function (): void {
        $this->ab->inA(function (): void {
            expect(fn () => app(RemoveMember::class)($this->manager, $this->coupleMembership->id))
                ->toThrow(GrantRefused::class);

            expect(Membership::query()->whereKey($this->coupleMembership->id)->exists())->toBeTrue();

            $event = AuditEvent::query()->sole();
            expect($event->action)->toBe(AuditAction::GrantRefused)
                ->and($event->meta)->toBe(['rule' => 'last_couple']);
        });
    });

    it('lets a spouse remove another spouse while one remains', function (): void {
        [, , $second] = makeMember($this, couple: true);

        $this->ab->inA(fn () => app(RemoveMember::class)($this->couple, $second->id));

        expect($this->ab->inA(fn () => Membership::query()->whereKey($second->id)->exists()))->toBeFalse();
    });

    it('refuses a co-organizer holding every permission the removal of a spouse, audited by rule only (55b3)', function (): void {
        [, , $second] = makeMember($this, couple: true);
        [$powerful, $powerfulPerson] = makeMember($this, manager: true);
        $this->ab->inA(function () use ($powerfulPerson): void {
            foreach (Permission::cases() as $permission) {
                if (! Grant::query()->where('person_id', $powerfulPerson->id)->where('permission', $permission->value)->exists()) {
                    Grant::factory()->forPerson($powerfulPerson)->permission($permission)->create();
                }
            }
        });

        $this->ab->inA(function () use ($powerful, $second): void {
            expect(fn () => app(RemoveMember::class)($powerful, $second->id))
                ->toThrow(GrantRefused::class, 'Only a spouse can remove a spouse.');

            expect(Membership::query()->whereKey($second->id)->exists())->toBeTrue();

            $event = AuditEvent::query()->sole();
            expect($event->action)->toBe(AuditAction::GrantRefused)
                ->and($event->meta)->toBe(['rule' => 'couple_only']);
        });
    });

    it('does not count a spouse of another wedding as a spouse here (55b3, A/B)', function (): void {
        [, , $second] = makeMember($this, couple: true);
        // Spouse in B, but only a co-organizer holding every permission in A.
        [$powerful, $powerfulPerson] = makeMember($this, manager: true);
        $this->ab->inB(fn () => Membership::factory()->create(['user_id' => $powerful->id, 'person_id' => Person::factory()->create()->id]));
        $this->ab->inA(function () use ($powerfulPerson): void {
            foreach (Permission::cases() as $permission) {
                if (! Grant::query()->where('person_id', $powerfulPerson->id)->where('permission', $permission->value)->exists()) {
                    Grant::factory()->forPerson($powerfulPerson)->permission($permission)->create();
                }
            }
        });

        $this->ab->inA(function () use ($powerful, $second): void {
            $removable = app(ListTeamMembers::class)($powerful)->toArray()['members'];

            expect(collect($removable)->firstWhere('membershipId', $second->id)['removable'])->toBeFalse();

            expect(fn () => app(RemoveMember::class)($powerful, $second->id))->toThrow(GrantRefused::class, 'Only a spouse can remove a spouse.');

            expect(Membership::query()->whereKey($second->id)->exists())->toBeTrue()
                ->and(AuditEvent::query()->sole()->meta)->toBe(['rule' => 'couple_only']);
        });
    });

    it('refuses to remove oneself', function (): void {
        $this->ab->inA(fn () => expect(fn () => app(RemoveMember::class)($this->manager, $this->managerMembership->id))
            ->toThrow(GrantRefused::class, 'own permissions'));
    });

    it('refuses to remove someone who holds more than the actor', function (): void {
        [, , $second] = makeMember($this, couple: true);

        $this->ab->inA(function () use ($second): void {
            expect(fn () => app(RemoveMember::class)($this->manager, $second->id))->toThrow(GrantRefused::class);
            expect(Membership::query()->whereKey($second->id)->exists())->toBeTrue();
        });
    });

    it('refuses an actor without team.manage', function (): void {
        $this->ab->inA(fn () => expect(fn () => app(RemoveMember::class)($this->target, $this->managerMembership->id))
            ->toThrow(GrantRefused::class, 'not allowed'));
    });

    it('cannot reach a membership of another wedding', function (): void {
        $this->ab->inA(function (): void {
            expect(fn () => app(RemoveMember::class)($this->couple, $this->membershipB->id))->toThrow(ModelNotFoundException::class);
        });

        expect($this->ab->inB(fn () => Membership::query()->whereKey($this->membershipB->id)->exists()))->toBeTrue();
    });
});

describe('team writes are serialized per wedding (m150)', function (): void {
    it('lets only one of two managers remove the other team.manage', function (): void {
        [$other, $otherPerson] = makeMember($this, manager: true);

        $this->ab->inA(function () use ($other, $otherPerson): void {
            app(RevokePermission::class)($this->manager, Permission::TeamManage, personId: $otherPerson->id);

            // La seconde demande relit les droits sous le verrou : `other` n'a plus `team.manage`.
            expect(fn () => app(RevokePermission::class)($other, Permission::TeamManage, personId: $this->managerPerson->id))
                ->toThrow(GrantRefused::class, 'not allowed');

            expect(app(ResolvePermissions::class)($this->manager)->has(Permission::TeamManage))->toBeTrue();
        });
    });

    it('takes the team lock of the wedding in the three team writes', function (): void {
        $weddingId = $this->ab->a->id;
        $seen = [];
        Grant::creating(function () use (&$seen, $weddingId): void {
            $seen[] = AdvisoryLock::isFree($weddingId, 'team');
        });
        Grant::deleting(function () use (&$seen, $weddingId): void {
            $seen[] = AdvisoryLock::isFree($weddingId, 'team');
        });
        Membership::deleting(function () use (&$seen, $weddingId): void {
            $seen[] = AdvisoryLock::isFree($weddingId, 'team');
        });

        $this->ab->inA(function (): void {
            app(GrantPermission::class)($this->couple, Permission::BudgetView, personId: $this->targetPerson->id);
            app(RevokePermission::class)($this->couple, Permission::BudgetView, personId: $this->targetPerson->id);
            app(RemoveMember::class)($this->couple, $this->targetMembership->id);
        });

        // Grant create, grant delete, then the direct grants and the membership of the removed member.
        expect(count($seen))->toBeGreaterThanOrEqual(4)->and(array_unique($seen))->toBe([false]);
    })->skip(fn (): bool => DB::connection()->getDriverName() !== 'pgsql', 'The advisory lock needs PostgreSQL (make test-pg).');
});
