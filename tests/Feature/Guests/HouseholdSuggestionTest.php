<?php

declare(strict_types=1);

use App\Domains\Access\Internal\InvitationLink;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\AccessLog;
use App\Domains\Guests\Internal\AddressKey;
use App\Domains\Guests\Internal\Attendance;
use App\Domains\Guests\Public\Actions\AcceptAllHouseholdSuggestions;
use App\Domains\Guests\Public\Actions\AcceptHouseholdSuggestion;
use App\Domains\Guests\Public\Actions\MovePersonToHousehold;
use App\Domains\Guests\Public\Data\AccessKind;
use App\Domains\Guests\Public\Exceptions\GuestsEditRefused;
use App\Domains\Guests\Public\Exceptions\HouseholdFull;
use App\Domains\Guests\Public\Exceptions\HouseholdMergeRefused;
use App\Domains\Guests\Public\Exceptions\PlusOneRefused;
use App\Domains\Guests\Public\Queries\SuggestHouseholds;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 57b : propositions de foyers (même adresse normalisée), fusion, déplacement d'une personne. Mariage du contexte seulement (S5).
 */

/** Les groupes tels que les mariés les voient : un groupe d'identifiants de foyers par proposition courante. @return list<list<string>> */
function shown(): array
{
    return array_map(
        fn ($suggestion): array => array_map(fn ($household): string => $household->id, $suggestion->households),
        app(SuggestHouseholds::class)(),
    );
}

function householdAt(?string $address, string $name = 'Foyer', int $people = 1): Household
{
    $household = Household::factory()->create(['name' => $name, 'address' => $address]);
    // S1 : le nom de famille des personnes suit le nom passé (comparé par `SuggestHouseholds`).
    Person::factory()->count($people)->create(['household_id' => $household->id, 'last_name' => $name]);

    return $household;
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();
    $this->editor = Membership::factory()->coOrganizer()->create(['person_id' => Person::factory()->create()->id])->user;
    $this->ab->actAsA();
});

describe('address key', function (): void {
    it('ignores case, accents, punctuation and spaces', function (): void {
        expect(AddressKey::of('  Rue de l’Église, 12 – 1800  VEVEY '))->toBe(AddressKey::of('rue de l eglise 12 1800 vevey'))
            ->and(AddressKey::of('Rue du Lac 4'))->not->toBe(AddressKey::of('Rue du Lac 14'));
    });

    it('has no key for an empty address', function (): void {
        expect(AddressKey::of(null))->toBeNull()
            ->and(AddressKey::of('   '))->toBeNull()
            ->and(AddressKey::of(' , - . '))->toBeNull();
    });
});

describe('suggestions', function (): void {
    it('groups households sharing a normalised address, the oldest is kept', function (): void {
        $first = householdAt('Rue du Lac 4, 1800 Vevey', 'Martin');
        $second = householdAt('rue du lac 4 1800 VEVEY', 'Dupont', 2);
        householdAt('Chemin des Vignes 12', 'Seul');

        $suggestions = app(SuggestHouseholds::class)();

        expect($suggestions)->toHaveCount(1)
            ->and($suggestions[0]->keepId)->toBe($first->id)
            ->and(array_map(fn ($household) => $household->id, $suggestions[0]->households))->toBe([$first->id, $second->id])
            ->and($suggestions[0]->people)->toBe(3)
            ->and($suggestions[0]->fits)->toBeTrue();
    });

    it('never groups by name alone or without an address', function (): void {
        householdAt(null, 'Famille Martin');
        householdAt(null, 'Famille Martin');
        householdAt('', 'Famille Martin');
        householdAt('  ', 'Famille Martin');
        householdAt('Rue A 1', 'Famille Martin');
        householdAt('Rue B 2', 'Famille Martin');

        expect(app(SuggestHouseholds::class)())->toBe([]);
    });

    it('ignores deleted households', function (): void {
        householdAt('Rue du Lac 4')->delete();
        householdAt('Rue du Lac 4');

        expect(app(SuggestHouseholds::class)())->toBe([]);
    });

    it('flags a suggestion that exceeds the household size', function (): void {
        config()->set('guests.max_household_members', 3);
        householdAt('Rue du Lac 4', 'A', 2);
        householdAt('Rue du Lac 4', 'B', 2);

        expect(app(SuggestHouseholds::class)()[0]->fits)->toBeFalse();
    });

    it('proposes only fused addresses on 150 fictional people, never across different names without a shared address', function (): void {
        $shared = [];

        for ($i = 0; $i < 50; $i++) {
            // 50 foyers de 3 personnes : 10 adresses partagées par deux foyers (variantes de casse), 30 adresses uniques.
            $address = $i < 20 ? 'Avenue '.intdiv($i, 2).' bis, 1000 Lausanne' : 'Route '.$i.', 1200 Genève';
            $household = householdAt($i < 20 && $i % 2 === 1 ? strtoupper($address) : $address, 'Famille '.fake()->unique()->lastName(), 3);

            if ($i < 20) {
                $shared[intdiv($i, 2)][] = $household->id;
            }
        }

        $suggestions = app(SuggestHouseholds::class)();

        expect(Person::query()->count())->toBe(151)
            ->and($suggestions)->toHaveCount(10);

        foreach ($suggestions as $suggestion) {
            $ids = array_map(fn ($household) => $household->id, $suggestion->households);
            sort($ids);
            expect($shared)->toContain($ids);
        }
    });

    it('never shows a household of another wedding (S5, A/B)', function (): void {
        $this->ab->seed(fn (string $label) => householdAt('Rue du Lac 4', $label));
        $this->ab->seed(fn (string $label) => householdAt('Rue du Lac 4', $label.'2'));
        $this->ab->actAsA();

        $this->ab->attackFromA(fn (TenantAB $ab) => app(SuggestHouseholds::class)());
        $this->ab->actAsA();

        expect(app(SuggestHouseholds::class)())->toHaveCount(1)
            ->and(app(SuggestHouseholds::class)()[0]->households[0]->name)->toBe('A');
    });
});

describe('accepting a suggestion', function (): void {
    it('merges people, answers, logs and the link into the oldest household and deletes the others', function (): void {
        $keep = householdAt('Rue du Lac 4', 'Martin', 2);
        $drop = householdAt('RUE DU LAC, 4', 'Dupont', 2);
        $dropPerson = Person::query()->where('household_id', $drop->id)->firstOrFail();
        $trashed = Person::factory()->create(['household_id' => $drop->id]);
        $trashed->delete();
        $drop->forceFill(['email' => 'foyer@example.test'])->save();
        $event = Event::factory()->create();
        $attendance = new Attendance;
        $attendance->forceFill(['event_id' => $event->id, 'person_id' => $dropPerson->id, 'answered_by_household_id' => $drop->id, 'status' => 'yes'])->save();
        $log = new AccessLog;
        $log->forceFill(['household_id' => $drop->id, 'kind' => AccessKind::Opened])->save();
        app(IssueInvitationLink::class)($this->editor, $drop->id);

        $keptId = app(AcceptHouseholdSuggestion::class)($this->editor, [$drop->id, $keep->id]);

        expect($keptId)->toBe($keep->id)
            ->and(Household::query()->pluck('id')->all())->toContain($keep->id)->not->toContain($drop->id)
            ->and(Person::query()->where('household_id', $keep->id)->count())->toBe(4)
            ->and(Person::withTrashed()->where('household_id', $keep->id)->count())->toBe(5)
            ->and($attendance->fresh()?->answered_by_household_id)->toBe($keep->id)
            ->and($log->fresh()?->household_id)->toBe($keep->id)
            ->and(InvitationLink::query()->where('household_id', $keep->id)->whereNull('revoked_at')->count())->toBe(1)
            ->and(InvitationLink::query()->where('household_id', $drop->id)->whereNull('revoked_at')->count())->toBe(0)
            ->and($keep->fresh()?->email)->toBe('foyer@example.test')
            ->and(app(SuggestHouseholds::class)())->toBe([]);

        $event = AuditEvent::query()->where('action', AuditAction::HouseholdsMerged->value)->sole();
        expect($event->subject_id)->toBe($keep->id)->and($event->meta)->toBe(['members' => 4]);
    });

    it('revokes the link of the merged household when the kept one already has one', function (): void {
        $keep = householdAt('Rue du Lac 4');
        $drop = householdAt('Rue du Lac 4');
        app(IssueInvitationLink::class)($this->editor, $keep->id);
        app(IssueInvitationLink::class)($this->editor, $drop->id);

        app(AcceptHouseholdSuggestion::class)($this->editor, [$keep->id, $drop->id]);

        expect(InvitationLink::query()->whereNull('revoked_at')->pluck('household_id')->all())->toBe([$keep->id]);
    });

    it('records the move of the link to the kept household without any token', function (): void {
        $keep = householdAt('Rue du Lac 4');
        $drop = householdAt('Rue du Lac 4');
        app(IssueInvitationLink::class)($this->editor, $drop->id);

        app(AcceptHouseholdSuggestion::class)($this->editor, [$keep->id, $drop->id]);

        $event = AuditEvent::query()->where('action', AuditAction::InvitationLinkMoved->value)->sole();
        expect($event->subject_id)->toBe($keep->id)->and($event->meta)->toBe(['from_household_id' => $drop->id]);
    });

    it('keeps a plus-one with the guest who brings it', function (): void {
        $keep = householdAt('Rue du Lac 4');
        $drop = householdAt('Rue du Lac 4', 'Dupont', 0);
        $guest = Person::factory()->create(['household_id' => $drop->id, 'plus_one_allowed' => true]);
        $plusOne = Person::factory()->create(['household_id' => $drop->id]);
        $plusOne->forceFill(['plus_one_of' => $guest->id])->save();

        app(AcceptHouseholdSuggestion::class)($this->editor, [$keep->id, $drop->id]);

        expect($plusOne->fresh()?->household_id)->toBe($keep->id)->and($plusOne->fresh()?->plus_one_of)->toBe($guest->id);
    });

    it('refuses households without a common address and writes nothing', function (): void {
        $a = householdAt('Rue A 1');
        $b = householdAt('Rue B 2');
        $none = householdAt(null);

        expect(fn () => app(AcceptHouseholdSuggestion::class)($this->editor, [$a->id, $b->id]))->toThrow(HouseholdMergeRefused::class)
            ->and(fn () => app(AcceptHouseholdSuggestion::class)($this->editor, [$none->id, householdAt(null)->id]))->toThrow(HouseholdMergeRefused::class)
            ->and(fn () => app(AcceptHouseholdSuggestion::class)($this->editor, [$a->id]))->toThrow(HouseholdMergeRefused::class)
            ->and(Household::query()->count())->toBe(5);
    });

    it('refuses a group that is no longer exactly a current suggestion', function (): void {
        $a = householdAt('Rue du Lac 4', 'A');
        $b = householdAt('Rue du Lac 4', 'B');
        $c = householdAt('Rue du Lac 4', 'C');

        $before = Household::query()->count();

        expect(fn () => app(AcceptHouseholdSuggestion::class)($this->editor, [$a->id, $b->id]))->toThrow(HouseholdMergeRefused::class)
            ->and(fn () => app(AcceptHouseholdSuggestion::class)($this->editor, [$a->id, $b->id, $c->id]))->not->toThrow(HouseholdMergeRefused::class)
            ->and(Household::query()->count())->toBe($before - 2);
    });

    it('refuses a merge above the household size', function (): void {
        config()->set('guests.max_household_members', 3);
        $a = householdAt('Rue du Lac 4', 'A', 2);
        $b = householdAt('Rue du Lac 4', 'B', 2);

        expect(fn () => app(AcceptHouseholdSuggestion::class)($this->editor, [$a->id, $b->id]))->toThrow(HouseholdFull::class)
            ->and(Household::query()->count())->toBe(3);
    });

    it('refuses an account without guests.edit', function (): void {
        $a = householdAt('Rue du Lac 4');
        $b = householdAt('Rue du Lac 4');
        $viewer = User::factory()->create();

        expect(fn () => app(AcceptHouseholdSuggestion::class)($viewer, [$a->id, $b->id]))->toThrow(GuestsEditRefused::class);
    });

    it('answers not found for a household of B and leaves B intact (A/B)', function (): void {
        $a = householdAt('Rue du Lac 4');
        [, $b] = $this->ab->seed(fn (string $label) => householdAt('Rue du Lac 4', $label));
        $this->ab->actAsA();

        expect(fn () => app(AcceptHouseholdSuggestion::class)($this->editor, [$a->id, $b->id]))->toThrow(ModelNotFoundException::class);

        $this->ab->assertBIntact();
    });
});

describe('accepting all suggestions', function (): void {
    it('merges every suggestion that fits and leaves the others', function (): void {
        config()->set('guests.max_household_members', 3);
        householdAt('Rue 1', 'Alpha');
        householdAt('Rue 1', 'Alpha');
        householdAt('Rue 2', 'Beta');
        householdAt('Rue 2', 'Beta');
        householdAt('Rue 3', 'Gamma', 2);
        householdAt('Rue 3', 'Gamma', 2);
        householdAt('Rue 4', 'D');

        $merged = app(AcceptAllHouseholdSuggestions::class)($this->editor, shown());

        expect($merged)->toBe(['merged' => 2, 'ignored' => 1, 'mixed' => 0])
            ->and(Household::query()->count())->toBe(6)
            ->and(Person::query()->count())->toBe(10)
            ->and(app(SuggestHouseholds::class)())->toHaveCount(1);
    });

    it('ignores a household added to the address after the display and a group that was never shown', function (): void {
        $a = householdAt('Rue 1', 'Alpha');
        $b = householdAt('Rue 1', 'Alpha');
        $c = householdAt('Rue 2', 'Beta');
        $d = householdAt('Rue 2', 'Beta');
        $shown = shown();
        $late = householdAt('Rue 1', 'Late');
        $other = householdAt('Rue 9', 'X');
        $other2 = householdAt('Rue 8', 'Y');

        $result = app(AcceptAllHouseholdSuggestions::class)($this->editor, [...$shown, [$other->id, $other2->id], [$c->id], [$c->id, $c->id, $d->id]]);

        expect($result['merged'])->toBe(1)
            ->and($result['ignored'])->toBe(4)
            ->and(Household::query()->whereKey([$a->id, $b->id, $late->id])->count())->toBe(3)
            ->and(Household::query()->whereKey([$c->id, $d->id])->count())->toBe(1)
            ->and(Household::query()->whereKey([$other->id, $other2->id])->count())->toBe(2);
    });

    it('compares the family names of the people, not the household names (S1)', function (): void {
        // Même famille, foyers nommés autrement : pas mixte.
        $paul = Household::factory()->create(['name' => 'Famille Gaillard', 'address' => 'Rue 3']);
        Person::factory()->create(['household_id' => $paul->id, 'last_name' => 'Gaillard']);
        $lea = Household::factory()->create(['name' => 'Léa', 'address' => 'Rue 3']);
        Person::factory()->create(['household_id' => $lea->id, 'last_name' => 'gaillard']);
        // Couple non marié : un nom commun suffit.
        $couple = Household::factory()->create(['name' => 'Rochat-Martin', 'address' => 'Rue 4']);
        Person::factory()->create(['household_id' => $couple->id, 'last_name' => 'Rochat']);
        Person::factory()->create(['household_id' => $couple->id, 'last_name' => 'Martin']);
        $parent = Household::factory()->create(['name' => 'Famille Martin', 'address' => 'Rue 4']);
        Person::factory()->create(['household_id' => $parent->id, 'last_name' => 'Martin']);
        // Nom de famille absent : on ne peut pas conclure, mixte par prudence.
        $unknown = Household::factory()->create(['name' => 'Famille Blanc', 'address' => 'Rue 5']);
        Person::factory()->create(['household_id' => $unknown->id, 'last_name' => null]);
        $blanc = Household::factory()->create(['name' => 'Famille Blanc bis', 'address' => 'Rue 5']);
        Person::factory()->create(['household_id' => $blanc->id, 'last_name' => 'Blanc']);

        $suggestions = collect(app(SuggestHouseholds::class)());

        expect($suggestions->firstWhere('address', 'Rue 3')->mixedFamilyNames)->toBeFalse()
            ->and($suggestions->firstWhere('address', 'Rue 4')->mixedFamilyNames)->toBeFalse()
            ->and($suggestions->firstWhere('address', 'Rue 5')->mixedFamilyNames)->toBeTrue();
    });

    it('leaves a group with different family names pending and counts it, but accepts it one by one', function (): void {
        $same1 = householdAt('Rue 1', 'Müller');
        $same2 = householdAt('Rue 1', '  MULLER ');
        $mixed1 = householdAt('Rue 2', 'Martin');
        $mixed2 = householdAt('Rue 2', 'Dupont');

        $suggestions = collect(app(SuggestHouseholds::class)());
        expect($suggestions->firstWhere('address', 'Rue 1')->mixedFamilyNames)->toBeFalse()
            ->and($suggestions->firstWhere('address', 'Rue 2')->mixedFamilyNames)->toBeTrue();

        $result = app(AcceptAllHouseholdSuggestions::class)($this->editor, shown());

        expect($result)->toBe(['merged' => 1, 'ignored' => 0, 'mixed' => 1])
            ->and(Household::query()->whereKey([$same1->id, $same2->id])->count())->toBe(1)
            ->and(Household::query()->whereKey([$mixed1->id, $mixed2->id])->count())->toBe(2)
            ->and(app(SuggestHouseholds::class)())->toHaveCount(1);

        app(AcceptHouseholdSuggestion::class)($this->editor, [$mixed1->id, $mixed2->id]);

        expect(Household::query()->whereKey([$mixed1->id, $mixed2->id])->count())->toBe(1);
    });

    it('does nothing without a suggestion', function (): void {
        householdAt('Rue 1');

        expect(app(AcceptAllHouseholdSuggestions::class)($this->editor, []))->toBe(['merged' => 0, 'ignored' => 0, 'mixed' => 0])
            ->and(AuditEvent::query()->where('action', AuditAction::HouseholdsMerged->value)->count())->toBe(0);
    });

    it('never merges the households of B (A/B)', function (): void {
        $this->ab->seed(fn (string $label) => householdAt('Rue du Lac 4', $label));
        $this->ab->seed(fn (string $label) => householdAt('Rue du Lac 4', $label.'2'));
        $this->ab->actAsA();

        $this->ab->attackFromA(fn (TenantAB $ab) => app(AcceptAllHouseholdSuggestions::class)($this->editor));

        $this->ab->assertBIntact();
    });
});

describe('moving a person', function (): void {
    it('moves a person, deletes the household left empty and logs it', function (): void {
        $from = householdAt('Rue du Lac 4', 'Seul');
        $to = householdAt('Rue du Lac 4', 'Cible');
        $person = Person::query()->where('household_id', $from->id)->firstOrFail();
        app(IssueInvitationLink::class)($this->editor, $from->id);

        app(MovePersonToHousehold::class)($this->editor, $person->id, $to->id);

        expect($person->fresh()?->household_id)->toBe($to->id)
            ->and(Household::query()->whereKey($from->id)->exists())->toBeFalse()
            ->and(InvitationLink::query()->whereNull('revoked_at')->count())->toBe(0)
            ->and(AuditEvent::query()->where('action', AuditAction::PersonMoved->value)->sole()->subject_id)->toBe($to->id);
    });

    it('keeps the source household when it still has people', function (): void {
        $from = householdAt(null, 'Source', 2);
        $to = householdAt(null, 'Cible');

        app(MovePersonToHousehold::class)($this->editor, Person::query()->where('household_id', $from->id)->firstOrFail()->id, $to->id);

        expect(Household::query()->whereKey($from->id)->exists())->toBeTrue()
            ->and(Person::query()->where('household_id', $to->id)->count())->toBe(2);
    });

    it('does nothing for the household the person already has', function (): void {
        $home = householdAt(null, 'Maison');

        app(MovePersonToHousehold::class)($this->editor, Person::query()->where('household_id', $home->id)->firstOrFail()->id, $home->id);

        expect(AuditEvent::query()->where('action', AuditAction::PersonMoved->value)->count())->toBe(0);
    });

    it('refuses a full target household', function (): void {
        config()->set('guests.max_household_members', 2);
        $from = householdAt(null, 'Source');
        $to = householdAt(null, 'Cible', 2);

        expect(fn () => app(MovePersonToHousehold::class)($this->editor, Person::query()->where('household_id', $from->id)->firstOrFail()->id, $to->id))->toThrow(HouseholdFull::class);
    });

    it('never separates a plus-one from the guest who brings it', function (): void {
        $from = householdAt(null, 'Source', 0);
        $to = householdAt(null, 'Cible');
        $guest = Person::factory()->create(['household_id' => $from->id, 'plus_one_allowed' => true]);
        $plusOne = Person::factory()->create(['household_id' => $from->id]);
        $plusOne->forceFill(['plus_one_of' => $guest->id])->save();

        expect(fn () => app(MovePersonToHousehold::class)($this->editor, $guest->id, $to->id))->toThrow(PlusOneRefused::class)
            ->and(fn () => app(MovePersonToHousehold::class)($this->editor, $plusOne->id, $to->id))->toThrow(PlusOneRefused::class)
            ->and($guest->fresh()?->household_id)->toBe($from->id);
    });

    it('answers not found for a person or household of B and leaves B intact (A/B)', function (): void {
        $mine = householdAt(null, 'Mien');
        $minePerson = Person::query()->where('household_id', $mine->id)->firstOrFail();
        [, $b] = $this->ab->seed(fn (string $label) => householdAt(null, $label));
        $bPerson = $this->ab->inB(fn () => Person::query()->firstOrFail());
        $this->ab->actAsA();

        expect(fn () => app(MovePersonToHousehold::class)($this->editor, $minePerson->id, $b->id))->toThrow(ModelNotFoundException::class)
            ->and(fn () => app(MovePersonToHousehold::class)($this->editor, $bPerson->id, $mine->id))->toThrow(ModelNotFoundException::class);

        $this->ab->assertBIntact();
    });
});

describe('routes', function (): void {
    $url = fn (string $path): string => 'https://'.config('hosts.app').'/w/alpha/guests/'.$path;

    it('merges a suggestion, merges all and moves a person for an editor', function () use ($url): void {
        $a = householdAt('Rue 1');
        $b = householdAt('Rue 1');
        $c = householdAt('Rue 2');
        $d = householdAt('Rue 2');
        $person = Person::query()->where('household_id', $d->id)->firstOrFail();

        $this->actingAs($this->editor)->post($url('households/merge'), ['household_ids' => [$a->id, $b->id]])->assertRedirect();
        $this->ab->actAsA();
        expect(Household::query()->count())->toBe(4);

        $this->actingAs($this->editor)->post($url('people/'.$person->id.'/move'), ['household_id' => $c->id])->assertRedirect();
        $this->ab->actAsA();
        expect($person->fresh()?->household_id)->toBe($c->id);

        $e = householdAt('Rue 3');
        householdAt('Rue 3');
        $this->actingAs($this->editor)->post($url('households/merge-all'), ['groups' => shown()])->assertRedirect();
        $this->ab->actAsA();
        expect(app(SuggestHouseholds::class)())->toBe([])->and($e->fresh())->not->toBeNull();
    });

    it('validates merge-all strictly and ignores a group modified after the display', function () use ($url): void {
        $a = householdAt('Rue 1');
        $b = householdAt('Rue 1');
        $shown = shown();
        householdAt('Rue 1');
        $before = Household::query()->count();
        $post = fn (array $payload) => $this->actingAs($this->editor)->post($url('households/merge-all'), $payload);

        $post([])->assertSessionHasErrors('groups');
        $post(['groups' => [['nope', $a->id]]])->assertSessionHasErrors('groups.0.0');
        $post(['groups' => [[$a->id]]])->assertSessionHasErrors('groups.0');
        $post(['groups' => [[$a->id, $a->id]]])->assertSessionHasErrors('groups.0.1');
        $post(['groups' => array_fill(0, 101, [$a->id, $b->id])])->assertSessionHasErrors('groups');
        $this->ab->actAsA();
        expect(Household::query()->count())->toBe($before);

        $post(['groups' => $shown])->assertRedirect()->assertSessionHasNoErrors();
        $this->ab->actAsA();
        expect(Household::query()->count())->toBe($before);
    });

    it('shows a form error for a stale suggestion', function () use ($url): void {
        $a = householdAt('Rue 1');
        $b = householdAt('Rue 2');

        $this->actingAs($this->editor)->post($url('households/merge'), ['household_ids' => [$a->id, $b->id]])->assertSessionHasErrors('household_ids');
    });

    it('answers 404 for a household of B over HTTP (A/B)', function () use ($url): void {
        $a = householdAt('Rue 1');
        [, $b] = $this->ab->seed(fn (string $label) => householdAt('Rue 1', $label));
        $this->ab->actAsA();

        $this->actingAs($this->editor)->post($url('households/merge'), ['household_ids' => [$a->id, $b->id]])->assertNotFound();
        $this->ab->assertBIntact();
    });

    it('is refused to a guest without an account', function () use ($url): void {
        auth()->logout();

        $this->post($url('households/merge-all'), ['groups' => [[Str::uuid()->toString(), Str::uuid()->toString()]]])->assertRedirect();
    });

    it('is throttled by guests-write', function () use ($url): void {
        config()->set('guests.write_rate_limit', 2);

        foreach ([200, 200] as $ignored) {
            $this->actingAs($this->editor)->post($url('households/merge-all'), ['groups' => []]);
        }

        $this->actingAs($this->editor)->post($url('households/merge-all'), ['groups' => []])->assertStatus(429);
    });
});

describe('guest list prop (57c)', function (): void {
    it('lists the suggestions with their people for an editor, and only the own wedding', function (): void {
        $first = householdAt('Rue 1', 'Un', 2);
        householdAt('rue 1', 'Deux', 1);
        $this->ab->seed(function (string $label): Household {
            householdAt('Rue 1', $label.'1');

            return householdAt('Rue 1', $label.'2');
        });
        $this->ab->actAsA();

        $this->actingAs($this->editor)->get('https://'.config('hosts.app').'/w/alpha/guests')->assertOk()
            ->assertInertia(fn ($page) => $page->component('wedding/guests')
                ->has('householdSuggestions', 1)
                ->where('householdSuggestions.0.keepId', $first->id)
                ->has('householdSuggestions.0.households.0.members', 2)
                ->has('householdSuggestions.0.households.1.members', 1)
                ->has('householdSuggestions.0.households.0.members.0', fn ($member) => $member->hasAll(['id', 'firstName', 'lastName'])));
    });

    it('sends no suggestion without guests.edit', function (): void {
        householdAt('Rue 1');
        householdAt('Rue 1');
        Gate::define('guests.edit', fn (): bool => false);

        $this->actingAs($this->editor)->get('https://'.config('hosts.app').'/w/alpha/guests')->assertOk()
            ->assertInertia(fn ($page) => $page->missing('householdSuggestions')->missing('mergeAll'));
    });

    it('sends the accept-all result when flashed, and null otherwise', function (): void {
        $url = 'https://'.config('hosts.app').'/w/alpha/guests';

        $this->actingAs($this->editor)->get($url)->assertInertia(fn ($page) => $page->where('mergeAll', null));
        $this->actingAs($this->editor)->withSession(['merge_all' => ['merged' => 2, 'ignored' => 1]])->get($url)
            ->assertInertia(fn ($page) => $page->where('mergeAll', ['merged' => 2, 'ignored' => 1]));
    });
});
