<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\AddPersonToGroup;
use App\Domains\Access\Public\Actions\GrantPermission;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Internal\AuditMetaSanitizer;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Compliance\Public\Queries\ListAuditEvents;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use App\Support\Tenancy\MissingWeddingContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ClassMorphViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 21 (S12) : journal d'audit des actions sensibles, lecture réservée aux mariés, aucune donnée de santé dans `meta`.
 * Test A/B : les événements de B (marqueur unique dans `meta`) ne sortent jamais d'une lecture ni d'une écriture de A.
 */

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();

    $this->couple = User::factory()->create();
    $this->couplePerson = $this->ab->inA(fn () => Person::factory()->create());
    $this->ab->inA(fn () => Membership::factory()->create(['user_id' => $this->couple->id, 'person_id' => $this->couplePerson->id]));

    $this->coOrganizer = User::factory()->create();
    $this->coOrganizerPerson = $this->ab->inA(fn () => Person::factory()->create());
    $this->ab->inA(fn () => Membership::factory()->coOrganizer()->create(['user_id' => $this->coOrganizer->id, 'person_id' => $this->coOrganizerPerson->id]));

    $this->target = $this->ab->inA(fn () => Person::factory()->create());
});

function rawMetaOfAllEvents(): string
{
    // Lecture brute, hors modèle : ce qui est réellement en base.
    return DB::table('audit_events')->pluck('meta')->implode('|');
}

describe('sanitizer', function (): void {
    it('removes health keys at any depth, whatever the spelling', function (): void {
        $clean = (new AuditMetaSanitizer)->sanitize([
            'permission' => 'budget.view',
            'allergies' => 'arachides',
            'Allergy' => 'x',
            'dietary_restrictions' => 'x',
            'régime' => 'x',
            'healthNotes' => 'x',
            'santé' => 'x',
            'nested' => ['ok' => 1, 'Food-Allergies' => 'x', 'deeper' => ['diet' => 'x', 'kept' => true]],
        ]);

        expect($clean)->toBe(['permission' => 'budget.view', 'nested' => ['ok' => 1, 'deeper' => ['kept' => true]]]);
    });

    it('keeps only scalars and bounds the size', function (): void {
        $sanitizer = new AuditMetaSanitizer;

        expect($sanitizer->sanitize(['object' => new stdClass, 'n' => 1, 'null' => null]))->toBe(['n' => 1, 'null' => null])
            ->and($sanitizer->sanitize(['big' => str_repeat('a', 5000)]))->toBe(['truncated' => true]);
    });
});

describe('RecordAuditEvent', function (): void {
    it('writes an event in the context wedding with the actor, the action and a mapped subject', function (): void {
        $this->ab->inA(function (): void {
            app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple, $this->target, ['permission' => Permission::BudgetView]);

            $event = AuditEvent::query()->sole();

            expect($event->wedding_id)->toBe($this->ab->a->id)
                ->and($event->actor_user_id)->toBe((string) $this->couple->getKey())
                ->and($event->action)->toBe(AuditAction::GrantAdded)
                ->and($event->subject_type)->toBe('person')
                ->and($event->subject_id)->toBe($this->target->id)
                ->and($event->meta)->toBe(['permission' => 'budget.view'])
                ->and($event->subject)->toBeInstanceOf(Person::class);
        });
    });

    it('never stores health data in meta, checked on the raw column', function (): void {
        $this->ab->inA(function (): void {
            foreach ([['allergies' => 'arachides-secret'], ['dietary' => 'halal-secret'], ['details' => ['health' => 'asthme-secret']]] as $meta) {
                expect(fn () => app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple, $this->target, $meta))->toThrow(InvalidArgumentException::class);
            }

            app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple, $this->target, ['permission' => 'guests.view']);

            expect(rawMetaOfAllEvents())->toBe('{"permission":"guests.view"}')
                ->and(DB::table('audit_events')->count())->toBe(1);
        });
    });

    it('accepts only the keys and types declared by the action schema', function (): void {
        $this->ab->inA(function (): void {
            $record = fn (AuditAction $action, array $meta) => fn () => app(RecordAuditEvent::class)($action, $this->couple, meta: $meta);

            // Texte libre, liste, synonymes, homoglyphe cyrillique (clé et valeur) : refusés.
            expect($record(AuditAction::GrantAdded, ['note' => 'allergie arachides']))->toThrow(InvalidArgumentException::class)
                ->and($record(AuditAction::GrantAdded, ['changes' => ['allergies', 'arachides']]))->toThrow(InvalidArgumentException::class)
                ->and($record(AuditAction::GrantAdded, ['arachide' => true]))->toThrow(InvalidArgumentException::class)
                ->and($record(AuditAction::GrantAdded, ['lactose' => 1]))->toThrow(InvalidArgumentException::class)
                ->and($record(AuditAction::GrantAdded, ['pregnant' => true]))->toThrow(InvalidArgumentException::class)
                ->and($record(AuditAction::GrantAdded, ["\u{0430}llergies" => 'x']))->toThrow(InvalidArgumentException::class)
                ->and($record(AuditAction::GrantAdded, ['permission' => 'allergie arachides']))->toThrow(InvalidArgumentException::class)
                ->and($record(AuditAction::GrantRefused, ['rule' => 'allergie arachides']))->toThrow(InvalidArgumentException::class)
                ->and($record(AuditAction::GrantRefused, ['rule' => ['not_held']]))->toThrow(InvalidArgumentException::class)
                ->and($record(AuditAction::GroupMemberAdded, ['person_id' => 'arachides']))->toThrow(InvalidArgumentException::class)
                ->and($record(AuditAction::GroupMemberRefused, ['permission' => Permission::BudgetView]))->toThrow(InvalidArgumentException::class)
                ->and($record(AuditAction::GroupMemberAdded, ['person_id' => Str::uuid7()->toString()."\n"]))->toThrow(InvalidArgumentException::class);

            expect(DB::table('audit_events')->count())->toBe(0);
        });
    });

    it('applies the schema to any creation, not only through the Action (m53)', function (): void {
        $this->ab->inA(function (): void {
            app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple, meta: ['permission' => Permission::GuestsView]);
            $event = AuditEvent::query()->firstOrFail();

            expect(fn () => (new AuditEvent)->forceFill(['action' => AuditAction::GrantAdded, 'meta' => ['note' => 'allergie arachides']])->save())
                ->toThrow(InvalidArgumentException::class)
                ->and(fn () => $event->replicate()->forceFill(['meta' => ['allergies' => 'arachides']])->save())
                ->toThrow(InvalidArgumentException::class);

            expect(DB::table('audit_events')->count())->toBe(1);
        });
    });

    it('declares a schema for every action', function (AuditAction $action): void {
        expect($action->metaSchema())->toBeArray();
    })->with(AuditAction::cases());

    it('needs a wedding context', function (): void {
        expect(fn () => app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple))->toThrow(MissingWeddingContext::class);
    });

    it('is append-only', function (): void {
        $this->ab->inA(function (): void {
            app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple);
            $event = AuditEvent::query()->sole();

            expect(function () use ($event): void {
                $event->by_platform_admin = true;
                $event->save();
            })->toThrow(LogicException::class)
                ->and(fn () => $event->delete())->toThrow(LogicException::class);
        });
    });

    it('is append-only for mass writes too', function (): void {
        $this->ab->inA(function (): void {
            app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple);

            foreach ([
                fn () => AuditEvent::query()->update(['by_platform_admin' => true]),
                fn () => AuditEvent::query()->delete(),
                fn () => AuditEvent::query()->forceDelete(),
                fn () => AuditEvent::query()->increment('id'),
                fn () => AuditEvent::query()->decrement('id'),
                fn () => AuditEvent::query()->incrementEach([], ['by_platform_admin' => true]),
                fn () => AuditEvent::query()->decrementEach([], ['meta' => '{"note":"allergie"}']),
                fn () => AuditEvent::query()->touch(),
                fn () => AuditEvent::query()->upsert([['id' => 'x']], ['id']),
                fn () => AuditEvent::query()->insertOrIgnore([['id' => 'x']]),
                fn () => AuditEvent::query()->updateOrInsert(['id' => 'x'], []),
                fn () => AuditEvent::query()->truncate(),
                fn () => AuditEvent::query()->where('action', 'grant.added')->delete(),
                fn () => AuditEvent::destroy(AuditEvent::query()->value('id')),
            ] as $attack) {
                expect($attack)->toThrow(LogicException::class);
            }

            expect(AuditEvent::query()->count())->toBe(1)
                ->and(AuditEvent::query()->where('by_platform_admin', true)->count())->toBe(0);
        });
    });

    it('purges only through the dedicated method, in the wedding of the context', function (): void {
        $this->ab->inB(fn () => app(RecordAuditEvent::class)(AuditAction::GrantAdded, null));
        $this->ab->inA(function (): void {
            app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple);

            expect(AuditEvent::query()->purgeOlderThan(now()->subDay()))->toBe(0)
                ->and(AuditEvent::query()->purgeOlderThan(now()->addDay()))->toBe(1);
        });
        expect($this->ab->inB(fn () => AuditEvent::query()->count()))->toBe(1);
    });
});

describe('morph map', function (): void {
    it('refuses a model class that is not mapped', function (): void {
        expect(fn () => (new Note)->getMorphClass())->toThrow(ClassMorphViolationException::class);

        $this->ab->inA(function (): void {
            $note = new Note;
            $note->id = (string) Str::uuid();

            expect(fn () => app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple, $note))->toThrow(InvalidArgumentException::class)
                ->and(AuditEvent::query()->count())->toBe(0);
        });
    });

    it('maps the audit subjects by alias, never by class name', function (): void {
        $this->ab->inA(function (): void {
            $group = Group::factory()->create();
            app(RecordAuditEvent::class)(AuditAction::GroupMemberAdded, $this->couple, $group);

            expect(DB::table('audit_events')->value('subject_type'))->toBe('group')
                ->and(AuditEvent::query()->sole()->subject)->toBeInstanceOf(Group::class);
        });
    });
});

describe('sensitive Actions feed the log', function (): void {
    it('logs a grant with the actor, the permission and the subject', function (): void {
        $this->ab->inA(function (): void {
            app(GrantPermission::class)($this->couple, Permission::BudgetView, personId: $this->target->id);

            $event = AuditEvent::query()->sole();

            expect($event->action)->toBe(AuditAction::GrantAdded)
                ->and($event->actor_user_id)->toBe((string) $this->couple->getKey())
                ->and($event->subject_type)->toBe('person')
                ->and($event->subject_id)->toBe($this->target->id)
                ->and($event->meta)->toBe(['permission' => 'budget.view', 'source' => 'manual']);
        });
    });

    it('does not log an idempotent replay of a grant', function (): void {
        $this->ab->inA(function (): void {
            app(GrantPermission::class)($this->couple, Permission::BudgetView, personId: $this->target->id);
            app(GrantPermission::class)($this->couple, Permission::BudgetView, personId: $this->target->id);

            expect(AuditEvent::query()->count())->toBe(1);
        });
    });

    it('logs a refusal with the actor and the rule, without any data about the target (m37)', function (): void {
        $this->ab->inA(function (): void {
            expect(fn () => app(GrantPermission::class)($this->coOrganizer, Permission::BudgetView, personId: $this->target->id))
                ->toThrow(GrantRefused::class);

            $event = AuditEvent::query()->sole();

            expect($event->action)->toBe(AuditAction::GrantRefused)
                ->and($event->actor_user_id)->toBe((string) $this->coOrganizer->getKey())
                ->and($event->meta)->toBe(['rule' => 'not_allowed', 'permission' => 'budget.view'])
                ->and($event->subject_type)->toBeNull()
                ->and($event->subject_id)->toBeNull()
                ->and(rawMetaOfAllEvents())->not->toContain($this->target->id)
                ->and(Grant::query()->count())->toBe(0);
        });
    });

    it('logs the refusal to change the own rights', function (): void {
        $this->ab->inA(function (): void {
            expect(fn () => app(GrantPermission::class)($this->couple, Permission::BudgetView, personId: $this->couplePerson->id))
                ->toThrow(GrantRefused::class);

            expect(AuditEvent::query()->sole()->meta)->toBe(['rule' => 'own_rights', 'permission' => 'budget.view']);
        });
    });

    it('logs adding a person to a group, and the refusals, without the target in a refusal', function (): void {
        $this->ab->inA(function (): void {
            $group = Group::factory()->create();
            app(AddPersonToGroup::class)($this->couple, $group->id, $this->target->id);

            expect(fn () => app(AddPersonToGroup::class)($this->couple, $group->id, $this->couplePerson->id))->toThrow(GrantRefused::class);

            $events = AuditEvent::query()->orderBy('created_at')->get();
            $refused = $events->firstWhere('action', AuditAction::GroupMemberRefused);
            $added = $events->firstWhere('action', AuditAction::GroupMemberAdded);

            expect($events)->toHaveCount(2)
                ->and($added?->subject_type)->toBe('group')
                ->and($added?->meta)->toBe(['person_id' => $this->target->id])
                ->and($refused?->meta)->toBe(['rule' => 'own_rights'])
                ->and($refused?->subject_id)->toBeNull();
        });
    });
});

describe('reading the log', function (): void {
    it('is reserved to the couple', function (): void {
        $this->ab->inA(function (): void {
            app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple, $this->target);

            expect(app(ListAuditEvents::class)($this->couple))->toHaveCount(1)
                ->and(fn () => app(ListAuditEvents::class)($this->coOrganizer))->toThrow(AuthorizationException::class);
        });
    });

    it('refuses a co-organizer even with every permission granted, and a platform admin without membership', function (): void {
        $this->ab->inA(function (): void {
            foreach (Permission::cases() as $permission) {
                if (! Grant::query()->where('person_id', $this->coOrganizerPerson->id)->where('permission', $permission->value)->exists()) {
                    Grant::factory()->forPerson($this->coOrganizerPerson)->permission($permission)->create();
                }
            }

            $admin = User::factory()->platformAdmin()->create();

            expect(fn () => app(ListAuditEvents::class)($this->coOrganizer))->toThrow(AuthorizationException::class)
                ->and(fn () => app(ListAuditEvents::class)($admin))->toThrow(AuthorizationException::class);
        });
    });

    it('lists the newest first, as DTOs', function (): void {
        $this->ab->inA(function (): void {
            app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple, meta: ['permission' => Permission::BudgetView]);
            $this->travel(1)->seconds();
            app(RecordAuditEvent::class)(AuditAction::GrantRefused, $this->couple, meta: ['rule' => 'own_rights']);

            $list = app(ListAuditEvents::class)($this->couple);

            expect(collect($list)->pluck('meta.rule')->all())->toBe(['own_rights', null])
                ->and($list[0]->action)->toBe(AuditAction::GrantRefused);
        });
    });
});

describe('isolation A/B', function (): void {
    beforeEach(function (): void {
        $this->ab->seed(function (string $label): AuditEvent {
            app(RecordAuditEvent::class)(AuditAction::GrantRefused, null, meta: ['rule' => 'own_rights']);

            return AuditEvent::query()->sole();
        });
    });

    it('does not show the events of B to the couple of A', function (): void {
        $this->ab->attackFromA(fn (TenantAB $ab) => app(ListAuditEvents::class)($this->couple));

        expect($this->ab->thrown)->toBeNull();
        $this->ab->assertAggregateEquals(fn () => AuditEvent::query()->count(), 1);
    });

    it('cannot rewrite or delete an event of B from A', function (): void {
        $this->ab->assertBlocked(function (TenantAB $ab): void {
            $victim = $ab->victims()[0];
            $victim->by_platform_admin = true;
            $victim->save();
        }, LogicException::class);
        $this->ab->assertBlocked(fn (TenantAB $ab) => $ab->victims()[0]->delete(), LogicException::class);
        $this->ab->assertBlocked(fn () => AuditEvent::query()->update(['by_platform_admin' => true, 'action' => 'grant.removed']), LogicException::class);
        $this->ab->assertBlocked(fn () => AuditEvent::query()->delete(), LogicException::class);
    });

    it('writes only in the wedding of the context', function (): void {
        $this->ab->inA(fn () => app(RecordAuditEvent::class)(AuditAction::GrantRefused, $this->couple));

        expect($this->ab->inB(fn () => AuditEvent::query()->count()))->toBe(1)
            ->and($this->ab->inA(fn () => AuditEvent::query()->count()))->toBe(2);
    });
});
