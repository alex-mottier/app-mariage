<?php

declare(strict_types=1);

pest()->group('front');

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Permission;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Compliance\Public\Queries\ListAuditLog;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 55d (S8, S12) : écran de lecture du journal d'audit. Mariés seulement ; libellés résolus côté serveur ; aucune
 * donnée de santé, aucun identifiant de compte ; `no-store, private` ; rien d'un autre mariage (A/B).
 */

function auditLogUrl(string $slug): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/audit-log';
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();

    $this->couple = User::factory()->create(['name' => 'Camille Mariée', 'email' => 'camille-audit@example.test']);
    $this->coOrganizer = User::factory()->create(['name' => 'Chris Orga']);
    $this->userB = User::factory()->create(['name' => 'Zoé Autre']);

    $this->ab->inA(function (): void {
        Membership::factory()->create(['user_id' => $this->couple->id, 'person_id' => Person::factory()->create()->id]);
        Membership::factory()->coOrganizer()->create(['user_id' => $this->coOrganizer->id, 'person_id' => Person::factory()->create()->id]);
    });
    $this->ab->inB(fn () => Membership::factory()->create(['user_id' => $this->userB->id, 'person_id' => Person::factory()->create()->id]));
});

it('shows the couple the events with names resolved on the server, newest first', function (): void {
    $this->ab->inA(function (): void {
        $person = Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Dupont']);
        $group = Group::factory()->create(['name' => 'Amis proches']);
        $this->travel(-2)->hours();
        app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple, $person, ['permission' => Permission::BudgetView]);
        $this->travelBack();
        app(RecordAuditEvent::class)(AuditAction::GroupMemberAdded, $this->coOrganizer, $group, ['person_id' => $person->id]);
    });

    $this->actingAs($this->couple)->get(auditLogUrl('alpha'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('wedding/audit-log')
            ->has('entries', 2)
            ->where('entries.0.action', 'group.member_added')
            ->where('entries.0.actorName', 'Chris Orga')
            ->where('entries.0.subjectName', 'Amis proches')
            ->where('entries.0.personName', 'Léa Dupont')
            ->where('entries.1.action', 'grant.added')
            ->where('entries.1.actorName', 'Camille Mariée')
            ->where('entries.1.subjectName', 'Léa Dupont')
            ->where('entries.1.permission', 'budget.view'));
});

it('exposes exactly the whitelisted keys, never an account id, an e-mail or the raw meta', function (): void {
    $person = $this->ab->inA(function () {
        $person = Person::factory()->create();
        app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple, $person, ['permission' => Permission::GuestsView]);

        return $person;
    });

    $entries = $this->ab->inA(fn () => array_map(fn ($entry) => $entry->toArray(), app(ListAuditLog::class)($this->couple)->entries));

    expect(array_keys($entries[0]))->toBe(['id', 'action', 'actorName', 'byPlatformAdmin', 'subjectType', 'subjectName', 'personName', 'permission', 'rule', 'count', 'allowed', 'createdAt']);

    $page = json_encode($this->actingAs($this->couple)->get(auditLogUrl('alpha'))->assertOk()->viewData('page')['props']['entries'], JSON_THROW_ON_ERROR);

    expect($page)->not->toContain((string) $this->couple->id)
        ->and($page)->not->toContain('camille-audit@example.test')
        ->and($page)->not->toContain($person->id)
        ->and($page)->not->toContain('meta')
        ->and($page)->not->toContain('actorUserId');
});

it('never shows health data, even if a raw row carries it (S12)', function (): void {
    $this->ab->inA(function (): void {
        app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple, null, ['permission' => Permission::GuestsView]);
        // Hors modèle : ce qu'une écriture directe ou un ancien code aurait laissé en base.
        DB::table('audit_events')->update(['meta' => json_encode(['permission' => 'guests.view', 'allergies' => 'arachides-secret', 'note' => 'asthme-secret'])]);
    });

    $html = $this->actingAs($this->couple)->get(auditLogUrl('alpha'))->assertOk()->getContent();

    expect($html)->not->toContain('arachides-secret')->not->toContain('asthme-secret')->not->toContain('allergies');
});

it('names neither the platform admin nor a deleted account', function (): void {
    $admin = User::factory()->create(['name' => 'Nom Admin Plateforme']);
    $this->ab->inA(function () use ($admin): void {
        app(RecordAuditEvent::class)(AuditAction::InvitationLinkRevealed, $admin, null, [], true);
    });

    $this->actingAs($this->couple)->get(auditLogUrl('alpha'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('entries.0.actorName', null)->where('entries.0.byPlatformAdmin', true));

    expect($this->actingAs($this->couple)->get(auditLogUrl('alpha'))->getContent())->not->toContain('Nom Admin Plateforme');
});

it('answers no-store, private and asks Inertia to encrypt the history (S8)', function (): void {
    $response = $this->actingAs($this->couple)->get(auditLogUrl('alpha'))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($response->viewData('page')['encryptHistory'] ?? null)->toBeTrue();
});

it('is refused to a co-organizer, even with every permission, and hidden from another wedding', function (): void {
    $this->ab->inA(function (): void {
        $person = Person::factory()->create();
        Membership::query()->where('user_id', $this->coOrganizer->id)->update(['person_id' => $person->id]);
        foreach (Permission::cases() as $permission) {
            Grant::factory()->forPerson($person)->permission($permission)->create();
        }
    });

    $this->actingAs($this->coOrganizer)->get(auditLogUrl('alpha'))->assertForbidden();
    $this->actingAs($this->userB)->get(auditLogUrl('alpha'))->assertNotFound();

    expect(fn () => $this->ab->inA(fn () => app(ListAuditLog::class)($this->coOrganizer)))->toThrow(AuthorizationException::class);
});

it('redirects a visitor to the login', function (): void {
    $this->get(auditLogUrl('alpha'))->assertRedirect();
});

it('never leaks the events, names or accounts of another wedding, even through a forged subject id (A/B)', function (): void {
    [, $personB] = $this->ab->seed(fn (string $label): Person => Person::factory()->create(['first_name' => $label, 'last_name' => 'Sujet']));
    $this->ab->inB(function () use ($personB): void {
        app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->userB, $personB, ['permission' => Permission::BudgetView]);
    });
    // A forged event of A that points at the person of B: the name must stay unresolved.
    $this->ab->inA(function () use ($personB): void {
        $event = new AuditEvent;
        $event->forceFill(['actor_user_id' => $this->userB->id, 'by_platform_admin' => false, 'action' => AuditAction::GrantAdded, 'meta' => [], 'subject_type' => 'person', 'subject_id' => $personB->id]);
        $event->created_at = now();
        $event->save();
    });

    $this->ab->attackOverHttp(fn () => $this->actingAs($this->couple)->get(auditLogUrl('alpha')));

    $this->actingAs($this->couple)->get(auditLogUrl('alpha'))
        ->assertInertia(fn ($page) => $page->has('entries', 1)->where('entries.0.subjectName', null));
});

it('only lists its own wedding events on each side', function (): void {
    $this->ab->inB(fn () => app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->userB, null, ['permission' => Permission::GuestsView]));

    $this->actingAs($this->couple)->get(auditLogUrl('alpha'))->assertInertia(fn ($page) => $page->has('entries', 0));
    $this->actingAs($this->userB)->get(auditLogUrl('bravo'))->assertInertia(fn ($page) => $page->has('entries', 1)->where('entries.0.actorName', 'Zoé Autre'));
});
