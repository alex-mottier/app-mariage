<?php

declare(strict_types=1);

pest()->group('front');

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ListTeamMembers;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 55b2b (S8, S9, S5) : liste de l'équipe et retrait d'un membre par HTTP. `team.manage` partout ; le DTO ne montre aucune
 * préférence personnelle ; la liste de A ne contient aucun membre de B (A/B).
 */

function teamUrl(string $slug, string $path = ''): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/team'.$path;
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();

    $this->couple = User::factory()->create(['name' => 'Camille Mariée', 'email' => 'camille@example.test']);
    $this->coOrganizer = User::factory()->create(['name' => 'Chris Orga', 'email' => 'chris@example.test']);
    $this->userB = User::factory()->create(['name' => 'Zoé Autre', 'email' => 'zoe-b@example.test']);

    [$this->coupleMembership, $this->coOrganizerMembership] = $this->ab->inA(function (): array {
        $couple = Membership::factory()->create(['user_id' => $this->couple->id, 'person_id' => Person::factory()->create(['first_name' => 'Camille', 'last_name' => 'Martin'])->id, 'pinned_at' => now(), 'last_opened_at' => now()]);
        $organizer = Membership::factory()->coOrganizer()->create(['user_id' => $this->coOrganizer->id, 'person_id' => Person::factory()->create()->id]);

        return [$couple, $organizer];
    });
    $this->membershipB = $this->ab->inB(fn () => Membership::factory()->create(['user_id' => $this->userB->id]));
});

describe('list', function (): void {
    it('lists the team as DTOs with identity and membership id, and no personal preference', function (): void {
        $this->actingAs($this->couple)->get(teamUrl('alpha'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('wedding/team')
                ->has('team.members', 2)
                ->where('team.members.0.membershipId', $this->coupleMembership->id)
                ->where('team.members.0.role', 'couple')
                ->where('team.members.0.accountName', 'Camille Mariée')
                ->where('team.members.0.accountEmail', 'camille@example.test')
                ->where('team.members.0.personName', 'Camille Martin')
                ->where('team.members.1.membershipId', $this->coOrganizerMembership->id)
                ->where('team.members.1.role', 'co_organizer'));
    });

    it('exposes exactly the whitelisted keys of a member, never pinned_at, last_opened_at or a secret', function (): void {
        $members = $this->ab->inA(fn () => app(ListTeamMembers::class)($this->couple)->toArray()['members']);
        $json = json_encode($members, JSON_THROW_ON_ERROR);

        foreach ($members as $member) {
            expect(array_keys($member))->toBe(['membershipId', 'role', 'accountName', 'accountEmail', 'personName', 'removable']);
        }

        expect($json)->not->toContain('pinned_at')->not->toContain('last_opened_at')->not->toContain('password')->not->toContain('remember_token');

        $props = $this->actingAs($this->couple)->get(teamUrl('alpha'))->assertOk()->viewData('page')['props'];
        $page = json_encode($props, JSON_THROW_ON_ERROR);

        expect($page)->not->toContain('pinned_at')->not->toContain('pinnedAt')->not->toContain('last_opened_at')->not->toContain('lastOpenedAt');
    });

    it('never lists a member of another wedding (A/B)', function (): void {
        $this->actingAs($this->couple)->get(teamUrl('alpha'))->assertOk()
            ->assertInertia(fn ($page) => $page->has('team.members', 2));

        $json = json_encode($this->ab->inA(fn () => app(ListTeamMembers::class)($this->couple)->toArray()), JSON_THROW_ON_ERROR);

        expect($json)->not->toContain($this->membershipB->id)->not->toContain('zoe-b@example.test');

        $this->actingAs($this->userB)->get(teamUrl('bravo'))->assertOk()
            ->assertInertia(fn ($page) => $page->has('team.members', 1)->where('team.members.0.membershipId', $this->membershipB->id));
    });

    it('is refused to a member without team.manage and to a member of another wedding', function (): void {
        $this->actingAs($this->coOrganizer)->get(teamUrl('alpha'))->assertForbidden();
        $this->actingAs($this->userB)->get(teamUrl('alpha'))->assertNotFound();
    });
});

describe('removable (m200)', function (): void {
    function removableById(array $members): array
    {
        return collect($members)->mapWithKeys(fn (array $member): array => [$member['membershipId'] => $member['removable']])->all();
    }

    it('marks the own row and the last couple as not removable, and the others as removable', function (): void {
        $this->actingAs($this->couple)->get(teamUrl('alpha'))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('team.members.0.removable', false)
                ->where('team.members.1.removable', true));
    });

    it('marks a member who holds more rights than the viewer as not removable, without naming a right', function (): void {
        $manager = User::factory()->create();
        $this->ab->inA(function () use ($manager): void {
            $person = Person::factory()->create();
            Membership::factory()->coOrganizer()->create(['user_id' => $manager->id, 'person_id' => $person->id]);
            Grant::factory()->forPerson($person)->permission(Permission::TeamManage)->create();
        });

        $members = $this->ab->inA(fn () => app(ListTeamMembers::class)($manager)->toArray()['members']);
        $removable = removableById($members);

        // The couple holds every right (not_held) and is the last couple (last_couple): neither can be removed by a co-organizer.
        expect($removable[$this->coupleMembership->id])->toBeFalse()
            ->and($removable[$this->coOrganizerMembership->id])->toBeTrue();
    });

    it('agrees with RemoveMember: a row marked not removable is refused (403 or form error) and kept, a removable one is removed', function (): void {
        $manager = User::factory()->create();
        $secondCouple = User::factory()->create();
        $this->ab->inA(function () use ($manager, $secondCouple): void {
            $person = Person::factory()->create();
            Membership::factory()->coOrganizer()->create(['user_id' => $manager->id, 'person_id' => $person->id]);
            Grant::factory()->forPerson($person)->permission(Permission::TeamManage)->create();
            // A second couple, so that `last_couple` (a form error) never masks `own_rights` and `not_held` (403).
            Membership::factory()->create(['user_id' => $secondCouple->id, 'person_id' => Person::factory()->create()->id]);
        });

        $refused = 0;
        $removedIds = [];

        foreach ([$this->couple, $manager] as $viewer) {
            $members = $this->ab->inA(fn () => app(ListTeamMembers::class)($viewer)->toArray()['members']);

            foreach ($members as $member) {
                $url = teamUrl('alpha', '/'.$member['membershipId']);

                if ($member['removable']) {
                    if ($viewer === $this->couple && $member['membershipId'] === $this->coOrganizerMembership->id) {
                        $this->actingAs($viewer)->delete($url)->assertRedirect(teamUrl('alpha'));
                        $removedIds[] = $member['membershipId'];
                    }

                    continue;
                }

                $refused++;
                // own_rights and not_held come back as a form error (m242), couple_only stays a 403.
                $response = $this->actingAs($viewer)->from(teamUrl('alpha'))->delete($url);
                $response->status() === 403 ? $response->assertForbidden() : $response->assertRedirect(teamUrl('alpha'))->assertSessionHasErrors('membership');
                expect($this->ab->inA(fn () => Membership::query()->whereKey($member['membershipId'])->exists()))->toBeTrue();
            }
        }

        expect($refused)->toBeGreaterThanOrEqual(2)
            ->and($removedIds)->toBe([$this->coOrganizerMembership->id])
            ->and($this->ab->inA(fn () => Membership::query()->whereKey($this->coOrganizerMembership->id)->exists()))->toBeFalse();
    });
});

describe('history', function (): void {
    it('asks Inertia to encrypt the browser history on the team page (m201)', function (): void {
        $this->actingAs($this->couple)->get(teamUrl('alpha'))->assertOk()->assertInertia(fn ($page) => $page->component('wedding/team'));

        expect($this->actingAs($this->couple)->get(teamUrl('alpha'))->viewData('page')['encryptHistory'] ?? null)->toBeTrue();
    });
});

describe('removal', function (): void {
    it('removes a member and redirects to the team', function (): void {
        $this->actingAs($this->couple)->delete(teamUrl('alpha', '/'.$this->coOrganizerMembership->id))->assertRedirect(teamUrl('alpha'));

        expect($this->ab->inA(fn () => Membership::query()->whereKey($this->coOrganizerMembership->id)->exists()))->toBeFalse();
    });

    it('refuses the removal of the last couple as a form error', function (): void {
        $manager = User::factory()->create();
        $this->ab->inA(function () use ($manager): void {
            $person = Person::factory()->create();
            Membership::factory()->coOrganizer()->create(['user_id' => $manager->id, 'person_id' => $person->id]);
            Grant::factory()->forPerson($person)->permission(Permission::TeamManage)->create();
        });

        $this->actingAs($manager)->from(teamUrl('alpha'))->delete(teamUrl('alpha', '/'.$this->coupleMembership->id))
            ->assertRedirect(teamUrl('alpha'))
            ->assertSessionHasErrors(['membership' => __('team.last_couple')]);

        expect($this->ab->inA(fn () => Membership::query()->whereKey($this->coupleMembership->id)->exists()))->toBeTrue();
    });

    it('refuses as a form error, not a 403, a removal whose rights changed since the page (not_held, own_rights, m242)', function (): void {
        $manager = User::factory()->create();
        [$managerMembership, $richer] = $this->ab->inA(function () use ($manager): array {
            $person = Person::factory()->create();
            $mine = Membership::factory()->coOrganizer()->create(['user_id' => $manager->id, 'person_id' => $person->id]);
            Grant::factory()->forPerson($person)->permission(Permission::TeamManage)->create();

            // Holds a right the manager does not hold (not_held).
            $otherPerson = Person::factory()->create();
            $other = Membership::factory()->coOrganizer()->create(['user_id' => User::factory()->create()->id, 'person_id' => $otherPerson->id]);
            Grant::factory()->forPerson($otherPerson)->permission(Permission::WeddingExport)->create();

            return [$mine, $other];
        });

        foreach ([$managerMembership, $richer] as $target) {
            $this->actingAs($manager)->from(teamUrl('alpha'))->delete(teamUrl('alpha', '/'.$target->id))
                ->assertRedirect(teamUrl('alpha'))
                ->assertSessionHasErrors(['membership' => __('team.removal_refused')]);

            expect($this->ab->inA(fn () => Membership::query()->whereKey($target->id)->exists()))->toBeTrue();
        }
    });

    it('answers 403 to a co-organizer holding every permission who removes a spouse, and marks the row not removable (55b3)', function (): void {
        $powerful = User::factory()->create();
        $second = $this->ab->inA(function () use ($powerful): Membership {
            $person = Person::factory()->create();
            Membership::factory()->coOrganizer()->create(['user_id' => $powerful->id, 'person_id' => $person->id]);
            foreach (Permission::cases() as $permission) {
                Grant::factory()->forPerson($person)->permission($permission)->create();
            }

            return Membership::factory()->create(['user_id' => User::factory()->create()->id, 'person_id' => Person::factory()->create()->id]);
        });

        $members = $this->ab->inA(fn () => app(ListTeamMembers::class)($powerful)->toArray()['members']);
        expect(removableById($members)[$second->id])->toBeFalse();

        $this->actingAs($powerful)->delete(teamUrl('alpha', '/'.$second->id))->assertForbidden();

        expect($this->ab->inA(fn () => Membership::query()->whereKey($second->id)->exists()))->toBeTrue();
    });

    it('checks whether the viewer is a spouse once per request, not once per row (55b3)', function (): void {
        $powerful = User::factory()->create();
        $this->ab->inA(function () use ($powerful): void {
            Membership::factory()->coOrganizer()->create(['user_id' => $powerful->id, 'person_id' => Person::factory()->create()->id]);
            Membership::factory()->count(3)->create();
        });

        $spouseChecks = 0;
        DB::listen(function ($query) use (&$spouseChecks, $powerful): void {
            if (str_contains($query->sql, 'select exists') && in_array($powerful->id, $query->bindings, true)) {
                $spouseChecks++;
            }
        });

        $this->ab->inA(fn () => app(ListTeamMembers::class)($powerful));

        expect($spouseChecks)->toBe(1);
    });

    it('answers 403 to a member without team.manage and 404 to a membership of another wedding', function (): void {
        $this->actingAs($this->coOrganizer)->delete(teamUrl('alpha', '/'.$this->coupleMembership->id))->assertForbidden();
        $this->actingAs($this->couple)->delete(teamUrl('alpha', '/'.$this->membershipB->id))->assertNotFound();

        expect($this->ab->inB(fn () => Membership::query()->whereKey($this->membershipB->id)->exists()))->toBeTrue();
    });

    it('answers 429 on the real removal route once the team-write limit is reached', function (): void {
        config()->set('guests.team_write_rate_limit', 2);
        $url = teamUrl('alpha', '/'.$this->membershipB->id);

        $this->actingAs($this->couple);
        $this->delete($url)->assertNotFound();
        $this->delete($url)->assertNotFound();
        $this->delete($url)->assertStatus(429);
    });
});
