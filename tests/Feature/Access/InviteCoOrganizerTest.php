<?php

declare(strict_types=1);

use App\Domains\Access\Internal\AccountInvitation;
use App\Domains\Access\Internal\AccountInvitationState;
use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\AcceptAccessLink;
use App\Domains\Access\Public\Actions\InviteCoOrganizer;
use App\Domains\Access\Public\Actions\RecordExpiredAccessLinks;
use App\Domains\Access\Public\Actions\RemoveMember;
use App\Domains\Access\Public\Actions\RevokeAccessLinksForPeople;
use App\Domains\Access\Public\Exceptions\AccessLinkRefused;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\CountPendingAccessLinks;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Actions\DeleteHousehold;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 55c1 (S1, S9) : l'invitation d'un co-organisateur ne donne jamais plus que ce que l'invitant détient, ni le rôle de
 * marié (m270, m318), relie un compte à une personne sans élever ses droits (m191), garde l'état du lien dans ses colonnes
 * (m328) et journalise l'invitation, l'acceptation et l'expiration sans jeton.
 */

/** @return array{User, Person} un gestionnaire d'équipe (co-organisateur plus `team.manage`) et sa personne */
function inviterWith(object $test, Permission ...$more): array
{
    $user = User::factory()->create();
    $person = $test->ab->inA(fn () => Person::factory()->create());
    $test->ab->inA(function () use ($user, $person, $more): void {
        Membership::factory()->coOrganizer()->create(['user_id' => $user->id, 'person_id' => $person->id]);

        foreach ([Permission::TeamManage, ...$more] as $permission) {
            Grant::factory()->forPerson($person)->permission($permission)->create();
        }
    });

    return [$user, $person];
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();
    $this->day = new DateInterval('P1D');
    [$this->manager, $this->managerPerson] = inviterWith($this, Permission::BudgetView, Permission::BudgetEdit);
    $this->newcomer = User::factory()->create();
    $this->ab->actAsA();
});

describe('authorization and presets', function (): void {
    it('needs team.manage', function (): void {
        $plain = User::factory()->create();
        $this->ab->inA(fn () => Membership::factory()->coOrganizer()->create(['user_id' => $plain->id]));
        $this->ab->actAsA();

        expect(fn () => app(InviteCoOrganizer::class)($plain, MembershipPreset::CoOrganizer, $this->day))->toThrow(AccessLinkRefused::class);
        expect(AccountInvitation::query()->count())->toBe(0);
    });

    it('refuses a stranger to the wedding', function (): void {
        expect(fn () => app(InviteCoOrganizer::class)(User::factory()->create(), MembershipPreset::CoOrganizer, $this->day))->toThrow(AccessLinkRefused::class);
    });

    it('issues both allowed presets and audits the invitation without the token', function (): void {
        $issued = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizerWithBudget, $this->day);
        $event = AuditEvent::query()->where('action', AuditAction::AccessLinkIssued)->sole();

        expect(AccountInvitation::query()->sole()->preset)->toBe(MembershipPreset::CoOrganizerWithBudget)
            ->and($event->meta)->toBe(['preset' => 'co_organizer_budget'])
            ->and(json_encode($event->getAttributes()))->not->toContain($issued->token);
        expect(app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day)->token)->toHaveLength(22);
    });

    it('refuses a preset above the rights of the inviter (budget.view)', function (): void {
        [$noBudget] = inviterWith($this);
        $this->ab->actAsA();

        expect(fn () => app(InviteCoOrganizer::class)($noBudget, MembershipPreset::CoOrganizerWithBudget, $this->day))
            ->toThrow(fn (AccessLinkRefused $refused) => expect($refused->rule())->toBe('not_held'));
        expect(AccountInvitation::query()->count())->toBe(0);
        expect(app(InviteCoOrganizer::class)($noBudget, MembershipPreset::CoOrganizer, $this->day)->token)->toHaveLength(22);
    });

    it('never issues the couple preset, even to an inviter holding every right', function (): void {
        $all = User::factory()->create();
        $person = $this->ab->inA(fn () => Person::factory()->create());
        $this->ab->inA(function () use ($all, $person): void {
            Membership::factory()->coOrganizer()->create(['user_id' => $all->id, 'person_id' => $person->id]);

            foreach (Permission::cases() as $permission) {
                Grant::factory()->forPerson($person)->permission($permission)->create();
            }
        });
        $this->ab->actAsA();

        expect(fn () => app(InviteCoOrganizer::class)($all, MembershipPreset::Couple, $this->day))
            ->toThrow(fn (AccessLinkRefused $refused) => expect($refused->rule())->toBe('couple_only'));
        expect(AccountInvitation::query()->count())->toBe(0)
            ->and(AuditEvent::query()->count())->toBe(0);
    });
});

describe('person link (m191)', function (): void {
    it('refuses a person whose groups give a right the inviter lacks (removed member recreated)', function (): void {
        // « Gestion » donne team.manage + guests.health.view ; le gestionnaire n'a pas la santé.
        $removed = User::factory()->create();
        $person = $this->ab->inA(fn () => Person::factory()->create());
        $this->ab->inA(function () use ($removed, $person): void {
            $group = Group::factory()->create();
            $group->people()->attach($person);
            Grant::factory()->forGroup($group)->permission(Permission::GuestsHealthView)->create();
            Membership::factory()->coOrganizer()->create(['user_id' => $removed->id, 'person_id' => $person->id]);
        });
        $this->ab->actAsA();
        $couple = User::factory()->create();
        $this->ab->inA(fn () => Membership::factory()->create(['user_id' => $couple->id]));
        $this->ab->actAsA();
        $membershipId = Membership::query()->where('user_id', $removed->id)->value('id');
        app(RemoveMember::class)($couple, $membershipId);

        expect(Membership::query()->where('person_id', $person->id)->exists())->toBeFalse();
        expect(fn () => app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day, $person->id))
            ->toThrow(fn (AccessLinkRefused $refused) => expect($refused->rule())->toBe('not_held'));
        expect(AccountInvitation::query()->count())->toBe(0);
    });

    it('links the account to a person whose rights the inviter holds, on acceptance', function (): void {
        $person = $this->ab->inA(fn () => Person::factory()->create());
        $this->ab->actAsA();
        $issued = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day, $person->id);

        app(AcceptAccessLink::class)($this->newcomer, $issued->token);

        expect(Membership::query()->where('user_id', $this->newcomer->id)->sole()->person_id)->toBe($person->id);
    });

    it('revokes the pending link of a person whose household is deleted, so it is refused afterwards (A1)', function (): void {
        $person = $this->ab->inA(fn () => Person::factory()->create());
        $this->ab->actAsA();
        $issued = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day, $person->id);
        $other = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day);

        app(DeleteHousehold::class)($this->manager, $person->household_id);

        expect(AccountInvitation::query()->findOrFail($issued->id)->state())->toBe(AccountInvitationState::Revoked)
            ->and(AccountInvitation::query()->findOrFail($other->id)->state())->toBe(AccountInvitationState::Pending)
            ->and(fn () => app(AcceptAccessLink::class)($this->newcomer, $issued->token))->toThrow(AccessLinkRefused::class)
            ->and(Membership::query()->where('user_id', $this->newcomer->id)->exists())->toBeFalse();
    });

    it('audits an automatic revocation with its own action, once per link, and not the replaced-by-new one', function (): void {
        $person = $this->ab->inA(fn () => Person::factory()->create());
        $this->ab->actAsA();
        $issued = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizerWithBudget, $this->day, $person->id);
        app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day);

        app(DeleteHousehold::class)($this->manager, $person->household_id);
        app(RevokeAccessLinksForPeople::class)([$person->id]);

        $event = AuditEvent::query()->where('action', AuditAction::AccessLinkAutoRevoked)->sole();

        expect($event->subject_id)->toBe($issued->id)
            ->and($event->actor_user_id)->toBeNull()
            ->and($event->meta)->toBe(['preset' => 'co_organizer_budget'])
            ->and(AuditEvent::query()->where('action', AuditAction::AccessLinkRevoked)->count())->toBe(0)
            ->and(json_encode($event->getAttributes()))->not->toContain($issued->token);
    });

    it('does not revoke nor audit an already expired link when its person is deleted', function (): void {
        $person = $this->ab->inA(fn () => Person::factory()->create());
        $this->ab->actAsA();
        $issued = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day, $person->id);
        AccountInvitation::query()->whereKey($issued->id)->update(['expires_at' => now()->subDay()]);

        app(DeleteHousehold::class)($this->manager, $person->household_id);

        expect(AccountInvitation::query()->findOrFail($issued->id)->state())->toBe(AccountInvitationState::Expired)
            ->and(AuditEvent::query()->where('action', AuditAction::AccessLinkAutoRevoked)->count())->toBe(0);
    });

    it('rejects in the database a person of another wedding (composite key, ADR 007)', function (): void {
        $foreign = $this->ab->inB(fn () => Person::factory()->create());
        $issued = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day);

        expect(fn () => DB::table('account_invitations')->where('id', $issued->id)->update(['person_id' => $foreign->id]))
            ->toThrow(QueryException::class);
    });

    it('does not count a revoked link as pending', function (): void {
        $issued = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day);
        app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day);
        expect(app(CountPendingAccessLinks::class)())->toBe(2);

        AccountInvitation::query()->findOrFail($issued->id)->forceFill(['revoked_at' => now()])->save();

        expect(app(CountPendingAccessLinks::class)())->toBe(1);
    });

    it('refuses a person already linked to an account, and an unknown or foreign one', function (): void {
        expect(fn () => app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day, $this->managerPerson->id))
            ->toThrow(fn (AccessLinkRefused $refused) => expect($refused->rule())->toBe('person_unavailable'));

        $foreign = $this->ab->inB(fn () => Person::factory()->create());
        $this->ab->actAsA();
        expect(fn () => app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day, $foreign->id))
            ->toThrow(ModelNotFoundException::class);
        expect(fn () => app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day, (string) Str::uuid()))
            ->toThrow(ModelNotFoundException::class);
        expect(AccountInvitation::query()->count())->toBe(0);
    });

    it('refuses on acceptance when the inviter lost a right since the invitation, and consumes nothing', function (): void {
        $issued = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizerWithBudget, $this->day);
        Grant::query()->where('person_id', $this->managerPerson->id)->where('permission', Permission::BudgetView->value)->delete();

        expect(fn () => app(AcceptAccessLink::class)($this->newcomer, $issued->token))->toThrow(AccessLinkRefused::class);
        expect(AccountInvitation::query()->sole()->consumed_at)->toBeNull()
            ->and(Membership::query()->where('user_id', $this->newcomer->id)->exists())->toBeFalse();
    });

    it('refuses on acceptance when the inviter lost team.manage', function (): void {
        $issued = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day);
        Grant::query()->where('person_id', $this->managerPerson->id)->where('permission', Permission::TeamManage->value)->delete();

        expect(fn () => app(AcceptAccessLink::class)($this->newcomer, $issued->token))->toThrow(AccessLinkRefused::class);
        expect(Membership::query()->where('user_id', $this->newcomer->id)->exists())->toBeFalse();
    });

    it('takes guests then team, never the reverse, with no deadlock', function (): void {
        $person = $this->ab->inA(fn () => Person::factory()->create());
        $this->ab->actAsA();
        $order = [];
        DB::listen(function ($query) use (&$order): void {
            if (str_contains($query->sql, 'pg_advisory_xact_lock')) {
                $order[] = (string) preg_replace('/^wedding:[^:]+:/', '', (string) $query->bindings[0]);
            }
        });

        $issued = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day, $person->id);
        $inviteOrder = array_values(array_unique($order));
        $order = [];
        app(AcceptAccessLink::class)($this->newcomer, $issued->token);

        expect($inviteOrder)->toBe(['guests', 'team'])
            ->and(array_values(array_unique($order)))->toBe(['guests', 'team']);
    })->skip(fn (): bool => DB::connection()->getDriverName() !== 'pgsql', 'The advisory locks need PostgreSQL.');
});

describe('link state (m328)', function (): void {
    it('tells revoked from accepted without reading consumed_by, and refuses a revoked link', function (): void {
        $issued = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day);
        $revoked = AccountInvitation::query()->findOrFail($issued->id);
        expect($revoked->state())->toBe(AccountInvitationState::Pending);

        $revoked->forceFill(['revoked_at' => now()])->save();
        expect(fn () => app(AcceptAccessLink::class)($this->newcomer, $issued->token))->toThrow(AccessLinkRefused::class);
        expect($revoked->fresh()->state())->toBe(AccountInvitationState::Revoked)
            ->and($revoked->fresh()->consumed_by)->toBeNull();

        $accepted = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day);
        app(AcceptAccessLink::class)($this->newcomer, $accepted->token);
        // Compte effacé (m320) : `consumed_by` redevient nul sans que le lien cesse d'être accepté.
        DB::table('account_invitations')->where('id', $accepted->id)->update(['consumed_by' => null]);
        $row = AccountInvitation::query()->findOrFail($accepted->id);

        expect($row->consumed_by)->toBeNull()
            ->and($row->state())->toBe(AccountInvitationState::Accepted)
            ->and($row->state())->not->toBe($revoked->fresh()->state());
    });

    it('reads an unaccepted past link as expired', function (): void {
        $issued = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day);
        Date::setTestNow(now()->addDays(2));

        expect(AccountInvitation::query()->findOrFail($issued->id)->state())->toBe(AccountInvitationState::Expired);
        Date::setTestNow();
    });
});

describe('audit', function (): void {
    it('audits the acceptance and, once only, the expiration, without the token', function (): void {
        $accepted = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day);
        app(AcceptAccessLink::class)($this->newcomer, $accepted->token);
        $stale = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizerWithBudget, new DateInterval('PT1H'));
        $wedding = $this->ab->a;
        Date::setTestNow(now()->addHours(2));

        expect(fn () => app(AcceptAccessLink::class)(User::factory()->create(), $stale->token))->toThrow(AccessLinkRefused::class);
        expect(fn () => app(AcceptAccessLink::class)(User::factory()->create(), $stale->token))->toThrow(AccessLinkRefused::class);
        expect(app(RecordExpiredAccessLinks::class)($wedding))->toBe(0);
        Date::setTestNow();

        $this->ab->actAsA();
        $expired = AuditEvent::query()->where('action', AuditAction::AccessLinkExpired)->sole();

        expect($expired->meta)->toBe(['preset' => 'co_organizer_budget'])
            ->and($expired->subject_id)->toBe($stale->id)
            ->and($expired->actor_user_id)->toBeNull()
            ->and(AuditEvent::query()->where('action', AuditAction::AccessLinkAccepted)->count())->toBe(1)
            ->and(json_encode(AuditEvent::query()->get()->map->getAttributes()))->not->toContain($stale->token)->not->toContain($accepted->token);
    });

    it('does not record the expiration of an accepted or revoked link', function (): void {
        $revoked = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, new DateInterval('PT1H'));
        AccountInvitation::query()->findOrFail($revoked->id)->forceFill(['revoked_at' => now()])->save();
        Date::setTestNow(now()->addHours(2));

        expect(app(RecordExpiredAccessLinks::class)($this->ab->a))->toBe(0);
        Date::setTestNow();
    });
});

describe('isolation A/B (S5)', function (): void {
    it('records expiry only for the wedding it is called on, and a link of A is not accepted in B', function (): void {
        $issued = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, new DateInterval('PT1H'));
        Date::setTestNow(now()->addHours(2));

        expect(app(RecordExpiredAccessLinks::class)($this->ab->b))->toBe(0)
            ->and(app(RecordExpiredAccessLinks::class)($this->ab->a))->toBe(1);
        Date::setTestNow();
        expect(fn () => app(AcceptAccessLink::class)($this->newcomer, $issued->token, $this->ab->b->id))->toThrow(AccessLinkRefused::class);
    });
});

describe('acceptance page (m337)', function (): void {
    it('keeps the GET free of database reads and of the wedding or inviter name, and consumes the link on POST only', function (): void {
        $this->withoutVite();
        $person = $this->ab->inA(fn () => Person::factory()->create());
        $this->ab->actAsA();
        $token = app(InviteCoOrganizer::class)($this->manager, MembershipPreset::CoOrganizer, $this->day, $person->id)->token;
        $url = 'https://'.config('hosts.app').'/invitation/'.$token;

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $get = $this->get($url);
        $accountQueries = array_filter($queries, fn (string $sql): bool => str_contains($sql, 'account_invitations') || str_contains($sql, 'weddings') || str_contains($sql, 'people'));

        $get->assertOk();
        expect($accountQueries)->toBe([])
            ->and(json_encode($get->viewData('page')['props']))
            ->not->toContain($token)->not->toContain($this->ab->a->slug)->not->toContain((string) $this->manager->name)->not->toContain((string) $this->manager->email);
        expect(AccountInvitation::query()->whereNotNull('consumed_at')->count())->toBe(0);

        $this->actingAs($this->newcomer)->post($url)->assertRedirect();
        $this->ab->actAsA();
        expect(Membership::query()->where('user_id', $this->newcomer->id)->sole()->person_id)->toBe($person->id)
            ->and(AccountInvitation::query()->whereNotNull('consumed_at')->count())->toBe(1);
    });
});
