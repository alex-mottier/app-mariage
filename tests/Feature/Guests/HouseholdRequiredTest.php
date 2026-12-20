<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Public\Actions\AttachPeopleToOwnHousehold;
use App\Domains\Guests\Public\Actions\CreatePerson;
use App\Domains\Guests\Public\Actions\DeleteHousehold;
use App\Domains\Guests\Public\Actions\UpdateHousehold;
use App\Domains\Guests\Public\Actions\UpdatePerson;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Data\HouseholdMemberInput;
use App\Domains\Guests\Public\Data\PersonInput;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 24e1 : tout invité a un foyer. Les personnes d'avant la règle sont rattachées à un foyer à leur nom, mariage par
 * mariage (S5, A/B), puis `people.household_id` est obligatoire en base : aucune Action ne peut laisser une personne sans foyer.
 */

/** Rend la colonne nullable (état d'avant la tâche) pour fabriquer des personnes sans foyer ; annulé avec la transaction du test. */
function allowPeopleWithoutHousehold(): void
{
    // SQLite : reconstruire `people` échoue tant qu'un déclencheur d'une autre table la nomme (`consents`, 34a) ; le mode
    // historique de `ALTER TABLE` ne revalide pas les déclencheurs (sans effet sous Postgres).
    $sqlite = DB::getDriverName() === 'sqlite';
    $sqlite && DB::statement('PRAGMA legacy_alter_table = ON');

    try {
        (require base_path('database/migrations/2026_12_12_100100_make_people_household_id_not_null.php'))->down();
    } finally {
        $sqlite && DB::statement('PRAGMA legacy_alter_table = OFF');
    }
}

function runAttachMigration(): void
{
    (require base_path('database/migrations/2026_12_12_100000_attach_people_without_household.php'))->up();
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
});

describe('data migration', function (): void {
    beforeEach(fn () => allowPeopleWithoutHousehold());

    it('gives each person without household a household of one named after her, deleted people included', function (): void {
        $this->ab->actAsA();
        $anouk = Person::factory()->create(['first_name' => 'Anouk', 'last_name' => 'Zeller', 'household_id' => null]);
        $solo = Person::factory()->create(['first_name' => 'Madonna', 'last_name' => null, 'household_id' => null]);
        $gone = Person::factory()->create(['first_name' => 'Ancien', 'last_name' => 'Invité', 'household_id' => null]);
        $gone->delete();
        $kept = Person::factory()->create();
        $keptHousehold = $kept->household_id;

        expect(app(AttachPeopleToOwnHousehold::class)())->toBe(3);

        expect(Person::query()->whereNull('household_id')->count())->toBe(0)
            ->and(Household::query()->findOrFail($anouk->fresh()->household_id)->name)->toBe('Anouk Zeller')
            ->and(Household::query()->findOrFail($solo->fresh()->household_id)->name)->toBe('Madonna')
            ->and($kept->fresh()->household_id)->toBe($keptHousehold)
            ->and(Household::query()->count())->toBe(3)
            ->and(Household::query()->onlyTrashed()->count())->toBe(1)
            ->and(Household::query()->onlyTrashed()->firstOrFail()->name)->toBe('Ancien Invité')
            ->and(Person::query()->onlyTrashed()->firstOrFail()->household_id)->toBe(Household::query()->onlyTrashed()->firstOrFail()->id);
    });

    it('gives the household of a deleted person the very same deletion date as the person', function (): void {
        $this->ab->actAsA();
        $gone = Person::factory()->create(['household_id' => null]);
        $gone->deleted_at = now()->subDays(12)->startOfSecond();
        $gone->save();

        app(AttachPeopleToOwnHousehold::class)();

        $household = Household::query()->onlyTrashed()->findOrFail($gone->fresh()->household_id);
        expect($household->deleted_at->toIso8601String())->toBe($gone->fresh()->deleted_at->toIso8601String());
    });

    it('is idempotent', function (): void {
        $this->ab->actAsA();
        Person::factory()->count(2)->create(['household_id' => null]);

        expect(app(AttachPeopleToOwnHousehold::class)())->toBe(2)
            ->and(app(AttachPeopleToOwnHousehold::class)())->toBe(0)
            ->and(Household::query()->count())->toBe(2);
    });

    it('works wedding by wedding and never reaches the other wedding from one context (A/B)', function (): void {
        [$a, $b] = $this->ab->seed(fn (string $label) => Person::factory()->create(['first_name' => $label, 'household_id' => null]));
        $this->ab->actAsA();

        expect(app(AttachPeopleToOwnHousehold::class)())->toBe(1);

        expect($this->ab->inA(fn () => Person::query()->findOrFail($a->id)->household_id))->not->toBeNull()
            ->and($this->ab->inB(fn () => Person::query()->findOrFail($b->id)->household_id))->toBeNull()
            ->and($this->ab->inB(fn () => Household::query()->count()))->toBe(0);
    });

    it('rattaches every wedding when the migration runs, each person to a household of her own wedding', function (): void {
        [$a, $b] = $this->ab->seed(fn (string $label) => Person::factory()->create(['first_name' => $label, 'household_id' => null]));
        app(WeddingContext::class)->clear();

        runAttachMigration();

        $householdA = $this->ab->inA(fn () => Person::query()->findOrFail($a->id)->household_id);
        $householdB = $this->ab->inB(fn () => Person::query()->findOrFail($b->id)->household_id);

        expect($householdA)->not->toBeNull()
            ->and($householdB)->not->toBeNull()
            ->and($this->ab->inA(fn () => Household::query()->find($householdB)))->toBeNull()
            ->and($this->ab->inB(fn () => Household::query()->find($householdA)))->toBeNull()
            ->and($this->ab->inB(fn () => Household::query()->findOrFail($householdB)->name))->toBe(trim($b->first_name.' '.$b->last_name));
    });

    it('lets the constraint migration fail rather than lose a person left without household', function (): void {
        $this->ab->actAsA();
        Person::factory()->create(['household_id' => null]);

        expect(fn () => (require base_path('database/migrations/2026_12_12_100100_make_people_household_id_not_null.php'))->up())->toThrow(QueryException::class);
    });
});

describe('constraint and Actions', function (): void {
    beforeEach(function (): void {
        $this->ab->actAsA();
        $this->editor = Membership::factory()->coOrganizer()->create(['person_id' => Person::factory()->create()->id])->user;
        $this->household = Household::factory()->create(['name' => 'Famille Martin']);
        $this->anna = Person::factory()->create(['first_name' => 'Anna', 'household_id' => $this->household->id]);
        $this->ben = Person::factory()->create(['first_name' => 'Ben', 'household_id' => $this->household->id]);
    });

    it('refuses a person without household in the database', function (): void {
        expect(fn () => Person::factory()->create(['household_id' => null]))->toThrow(QueryException::class);
    });

    it('gives a factory person a household by default', function (): void {
        expect(Person::factory()->create()->household_id)->not->toBeNull();
    });

    it('keeps every person of a household attached through UpdateHousehold, new members and removals included', function (): void {
        $input = new HouseholdInput('Famille Martin', null, null, [
            new HouseholdMemberInput($this->anna->id, 'Anna', 'Martin', PersonKind::Adult, null, null),
            new HouseholdMemberInput(null, 'Cléo', 'Martin', PersonKind::Child, null, null),
        ], [$this->anna->id, $this->ben->id]);

        // Les autres personnes du jeu ont un prénom aléatoire (factory) : on les écarte par id, pas par prénom.
        $others = Person::query()->withTrashed()->whereNotIn('id', [$this->anna->id, $this->ben->id])->pluck('id');

        app(UpdateHousehold::class)($this->editor, $this->household->id, $input);

        $people = Person::query()->withTrashed()->whereNotIn('id', $others)->get();

        expect($people)->toHaveCount(3)
            ->and($people->pluck('household_id')->unique()->all())->toBe([$this->household->id])
            ->and($people->firstWhere('first_name', 'Ben')->trashed())->toBeTrue();
    });

    it('keeps the household of a person through UpdatePerson, whatever the request says', function (): void {
        app(UpdatePerson::class)($this->editor, $this->anna->id, new PersonInput('Anna', 'Martin', PersonKind::Adult, null, null, null));

        expect($this->anna->fresh()->household_id)->toBe($this->household->id);
    });

    it('keeps the household of a deleted household member, so a restore finds her attached', function (): void {
        app(DeleteHousehold::class)($this->editor, $this->household->id);

        expect(Person::query()->withTrashed()->findOrFail($this->anna->id)->household_id)->toBe($this->household->id);
    });

    it('creates a household of one for a person added alone', function (): void {
        $id = app(CreatePerson::class)($this->editor, new PersonInput('Zoé', 'Bonvin', PersonKind::Adult, null, null));

        expect(Household::query()->findOrFail(Person::query()->findOrFail($id)->household_id)->name)->toBe('Zoé Bonvin');
    });
});
