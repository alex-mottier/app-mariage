<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Internal\ColumnGuesser;
use App\Domains\Guests\Internal\GuestImport;
use App\Domains\Guests\Internal\GuestImportRunner;
use App\Domains\Guests\Internal\ImportRowParser;
use App\Domains\Guests\Internal\ProcessGuestImport;
use App\Domains\Guests\Public\Actions\DiscardGuestImport;
use App\Domains\Guests\Public\Actions\StageGuestImport;
use App\Domains\Guests\Public\Actions\StartGuestImport;
use App\Domains\Guests\Public\Data\ColumnMapping;
use App\Domains\Guests\Public\Data\GuestImportStatus;
use App\Domains\Guests\Public\Exceptions\GuestImportNotReady;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Queries\ShowGuestImportPage;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Support\Spreadsheet\UnreadableSpreadsheet;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Spreadsheet\Fixtures;
use Tests\Support\Tenancy\AdvisoryLock;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 25 : import des invités depuis un tableur ou un copier-coller. Mariage du contexte seulement (S5, A/B) ; écriture
 * `guests.edit` (S9) ; fichier piégé et cellules dangereuses refusés (S15) ; plafond de personnes par mariage (m58, m60) ;
 * traitement dans un job qui porte le mariage (S6).
 */

const IMPORT_HEADER = ['Prénom', 'Nom', 'Foyer', 'Type', 'E-mail', 'Téléphone'];

/** @param list<list<string>> $rows */
function csvOf(array $rows, string $separator = ';'): string
{
    return implode("\n", array_map(fn (array $row): string => implode($separator, $row), $rows))."\n";
}

/** @return list<list<string>> */
function guestRows(int $count, string $prefix = 'Invité'): array
{
    $rows = [IMPORT_HEADER];

    for ($i = 1; $i <= $count; $i++) {
        $rows[] = ["{$prefix}{$i}", 'Martin', 'Foyer '.intdiv($i + 1, 2), $i % 5 === 0 ? 'enfant' : 'adulte', "invite{$i}@example.test", '+41 79 123 45 67'];
    }

    return $rows;
}

function standardMapping(): ColumnMapping
{
    return new ColumnMapping(0, 1, 2, 3, 4, 5);
}

function importUrl(string $slug, string $path = '', string $query = ''): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/guests/import'.$path.$query;
}

/** Envoie, valide la correspondance standard et traite (file synchrone en test) : renvoie l'import terminé. */
function runImport(string $content, ?ColumnMapping $mapping = null, bool $hasHeader = true): GuestImport
{
    $user = Membership::factory()->create()->user;
    $id = app(StageGuestImport::class)($user, $content);
    app(StartGuestImport::class)($id, $mapping ?? standardMapping(), $hasHeader);

    return GuestImport::query()->findOrFail($id);
}

describe('column guessing', function (): void {
    it('recognises French and English headers, without accents, case or punctuation', function (array $headers, array $expected): void {
        expect(app(ColumnGuesser::class)($headers)->toColumns())->toBe($expected);
    })->with([
        'french' => [IMPORT_HEADER, ['first_name' => 0, 'last_name' => 1, 'household' => 2, 'kind' => 3, 'email' => 4, 'phone' => 5, 'address' => null]],
        'shuffled and shouted' => [['E-MAIL', 'TÉL.', 'PRENOM', 'NOM DE FAMILLE'], ['first_name' => 2, 'last_name' => 3, 'household' => null, 'kind' => null, 'email' => 0, 'phone' => 1, 'address' => null]],
        'english' => [['First name', 'Last name', 'Household', 'Email', 'Phone'], ['first_name' => 0, 'last_name' => 1, 'household' => 2, 'kind' => null, 'email' => 3, 'phone' => 4, 'address' => null]],
        'long headers' => [['Nom du foyer', 'Prénom de l’invité', 'Courriel', 'Numéro de téléphone mobile'], ['first_name' => 1, 'last_name' => null, 'household' => 0, 'kind' => null, 'email' => 2, 'phone' => 3, 'address' => null]],
        'postal address' => [['Prénom', 'Adresse', 'E-mail'], ['first_name' => 0, 'last_name' => null, 'household' => null, 'kind' => null, 'email' => 2, 'phone' => null, 'address' => 1]],
        'postal address, other names' => [['First name', 'Rue', 'Address'], ['first_name' => 0, 'last_name' => null, 'household' => null, 'kind' => null, 'email' => null, 'phone' => null, 'address' => 1]],
        'e-mail address is not a postal address' => [['Prénom', 'Adresse e-mail', 'Adresse postale'], ['first_name' => 0, 'last_name' => null, 'household' => null, 'kind' => null, 'email' => 1, 'phone' => null, 'address' => 2]],
        'second e-mail address column stays unmapped' => [['Prénom', 'Courriel', 'Adresse électronique'], ['first_name' => 0, 'last_name' => null, 'household' => null, 'kind' => null, 'email' => 1, 'phone' => null, 'address' => null]],
        'nothing known' => [['A', 'B'], ['first_name' => null, 'last_name' => null, 'household' => null, 'kind' => null, 'email' => null, 'phone' => null, 'address' => null]],
    ]);

    it('never gives a column to two fields', function (): void {
        $columns = array_filter(app(ColumnGuesser::class)(['Nom', 'Nom', 'Prénom'])->toColumns(), fn (?int $column): bool => $column !== null);

        expect(count($columns))->toBe(count(array_unique($columns)));
    });
});

describe('row parsing', function (): void {
    it('reads the household address from the first row that has one, and refuses an over-long or formula address', function (): void {
        $mapping = new ColumnMapping(0, 1, 2, null, null, null, 3);
        [$households, $problems] = (function () use ($mapping): array {
            $parsed = app(ImportRowParser::class)([
                ['Prénom', 'Nom', 'Foyer', 'Adresse'],
                ['Marie', 'Martin', 'Famille Martin', ''],
                ['Paul', 'Martin', 'Famille Martin', 'Rue du Lac 4, 1800 Vevey'],
                ['Zoé', 'Martin', 'Famille Martin', 'Autre rue 9'],
                ['Anh', 'Nguyen', 'Famille Nguyen', ''],
                ['Mai', 'Nguyen', 'Famille Long', str_repeat('a', 301)],
                ['Léo', 'Nguyen', 'Famille Formule', '=HYPERLINK("x")'],
            ], $mapping, true, 20);

            return [$parsed->households, $parsed->problems];
        })();

        expect($households)->toHaveCount(2)
            ->and($households[0]->address)->toBe('Rue du Lac 4, 1800 Vevey')
            ->and($households[1]->address)->toBeNull()
            ->and($problems)->toBe([['row' => 6, 'reason' => 'too_long'], ['row' => 7, 'reason' => 'unsafe_cell']]);
    });

    function parseRows(array $rows, ?ColumnMapping $mapping = null, bool $header = true, int $maxMembers = 20): array
    {
        $parsed = app(ImportRowParser::class)($rows, $mapping ?? standardMapping(), $header, $maxMembers);

        return [$parsed->households, $parsed->problems];
    }

    it('groups rows with the same household, whatever the case, and gives each loose row its own household', function (): void {
        [$households, $problems] = parseRows([
            IMPORT_HEADER,
            ['Marie', 'Martin', 'Famille Martin', 'adulte', 'marie@example.test', ''],
            ['Paul', 'Martin', 'famille martin', 'adulte', '', '+41 79 000 00 00'],
            ['Zoé', 'Martin', 'FAMILLE MARTIN', 'Enfant', '', ''],
            ['Luc', 'Bernard', '', '', '', ''],
            ['Anne', '', '', '', '', ''],
        ]);

        expect($problems)->toBe([])
            ->and(array_map(fn ($h): string => $h->name, $households))->toBe(['Famille Martin', 'Bernard', 'Anne'])
            ->and(array_map(fn ($m): string => $m->firstName, $households[0]->members))->toBe(['Marie', 'Paul', 'Zoé'])
            ->and($households[0]->members[2]->kind)->toBe(PersonKind::Child)
            ->and($households[0]->members[0]->kind)->toBe(PersonKind::Adult)
            ->and($households[0]->email)->toBe('marie@example.test')
            ->and($households[0]->phone)->toBe('+41 79 000 00 00');
    });

    it('skips the header only when told so, and ignores blank rows', function (): void {
        [$withHeader] = parseRows([IMPORT_HEADER, ['Marie', '', '', '', '', ''], [], ['', '', '', '', '', '']]);
        [$withoutHeader] = parseRows([['Marie', '', '', '', '', ''], ['Paul', '', '', '', '', '']], header: false);

        expect($withHeader)->toHaveCount(1)->and($withoutHeader)->toHaveCount(2);
    });

    it('reports invalid rows by number and code, without their value, and imports the others', function (): void {
        [$households, $problems] = parseRows([
            IMPORT_HEADER,
            ['', 'Martin', '', '', '', ''],
            ['Marie', '', '', 'senior', '', ''],
            ['Paul', '', '', '', 'not an email', ''],
            ['Luc', '', '', '', '', 'call me'],
            [str_repeat('x', 101), '', '', '', '', ''],
            ['Anne', '', '', '', '', ''],
        ]);

        expect($problems)->toBe([
            ['row' => 2, 'reason' => 'first_name_missing'],
            ['row' => 3, 'reason' => 'kind_invalid'],
            ['row' => 4, 'reason' => 'email_invalid'],
            ['row' => 5, 'reason' => 'phone_invalid'],
            ['row' => 6, 'reason' => 'too_long'],
        ])->and($households)->toHaveCount(1);
    });

    it('refuses cells that a spreadsheet would run as a formula (S15)', function (string $cell, int $column): void {
        $row = ['Marie', 'Martin', '', '', '', ''];
        $row[$column] = $cell;

        [$households, $problems] = parseRows([IMPORT_HEADER, $row]);

        expect($households)->toBe([])
            ->and($problems)->toBe([['row' => 2, 'reason' => 'unsafe_cell']]);
    })->with([
        'formula in the first name' => ['=HYPERLINK("http://evil.test","x")', 0],
        'at-function in the last name' => ['@SUM(1+1)', 1],
        'plus in the household' => ['+cmd|\' /C calc\'!A0', 2],
        'minus in the first name' => ['-2+3', 0],
        'formula in the e-mail' => ['=1+1', 4],
        'at-sign in the phone' => ['@1', 5],
        'minus in the phone' => ['-1+1', 5],
    ]);

    it('lets a phone start with a plus, and a name keep an inner dash or equals sign', function (): void {
        [$households, $problems] = parseRows([IMPORT_HEADER, ['Anne-Sophie', 'Dupont-Martin', 'A=B', '', '', '+41 79 123 45 67']]);

        expect($problems)->toBe([])->and($households)->toHaveCount(1);
    });

    it('refuses a row once its household is full', function (): void {
        [$households, $problems] = parseRows([IMPORT_HEADER, ['A', '', 'F', '', '', ''], ['B', '', 'F', '', '', ''], ['C', '', 'F', '', '', '']], maxMembers: 2);

        expect($households[0]->members)->toHaveCount(2)
            ->and($problems)->toBe([['row' => 4, 'reason' => 'household_full']]);
    });
});

describe('actions (isolation A/B, S5)', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
    });

    it('stages a file with a preview of the first 5 rows and a guessed mapping, keeping the file out of the page data', function (): void {
        $user = Membership::factory()->create()->user;
        $id = app(StageGuestImport::class)($user, csvOf(guestRows(8)));

        $page = app(ShowGuestImportPage::class)($id);

        expect($page->current?->status)->toBe(GuestImportStatus::Staged)
            ->and($page->current?->headers)->toBe(IMPORT_HEADER)
            ->and($page->current?->preview)->toHaveCount(5)
            ->and($page->current?->preview[0][0])->toBe('Invité1')
            ->and($page->current?->rowCount)->toBe(9)
            ->and($page->current?->mapping->toColumns())->toBe(['first_name' => 0, 'last_name' => 1, 'household' => 2, 'kind' => 3, 'email' => 4, 'phone' => 5, 'address' => null])
            ->and($page->maxBytes)->toBe(2_097_152)
            ->and(json_encode($page))->not->toContain('payload');
    });

    it('imports into the wedding of the context only, and erases the file when done', function (): void {
        $this->ab->inB(fn () => Household::factory()->create(['name' => 'Foyer de B']));

        $import = runImport(csvOf(guestRows(6)));

        expect($import->status)->toBe(GuestImportStatus::Done)
            ->and($import->households_created)->toBe(3)
            ->and($import->people_created)->toBe(6)
            ->and($import->rows_skipped)->toBe(0)
            ->and($import->payload)->toBeNull()
            ->and($import->headers)->toBeNull()
            ->and($import->preview)->toBeNull()
            ->and($import->finished_at)->not->toBeNull()
            ->and(Person::query()->count())->toBe(6)
            ->and(Household::query()->pluck('name')->sort()->values()->all())->toBe(['Foyer 1', 'Foyer 2', 'Foyer 3'])
            ->and(Person::query()->where('first_name', 'Invité5')->firstOrFail()->kind)->toBe(PersonKind::Child)
            ->and($this->ab->inB(fn () => Household::query()->count()))->toBe(1)
            ->and($this->ab->inB(fn () => Person::query()->count()))->toBe(0)
            ->and($this->ab->inB(fn () => GuestImport::query()->count()))->toBe(0);
    });

    it('imports the valid rows and reports the others by row number only', function (): void {
        $rows = [...guestRows(2), ['=cmd()', 'Martin', '', '', '', ''], ['Luc', '', '', '', 'broken', '']];

        $import = runImport(csvOf($rows));

        expect($import->status)->toBe(GuestImportStatus::Done)
            ->and($import->people_created)->toBe(2)
            ->and($import->rows_skipped)->toBe(2)
            ->and($import->problems)->toBe([['row' => 4, 'reason' => 'unsafe_cell'], ['row' => 5, 'reason' => 'email_invalid']])
            ->and(Person::query()->where('first_name', 'like', '=%')->count())->toBe(0)
            ->and(json_encode($import->problems))->not->toContain('cmd');
    });

    it('imports an xlsx file and a pasted tab separated text', function (): void {
        $fromXlsx = runImport(Fixtures::xlsx(guestRows(3)));
        $fromPaste = runImport(csvOf(guestRows(2, 'Collé'), "\t"));

        expect($fromXlsx->status)->toBe(GuestImportStatus::Done)->and($fromXlsx->people_created)->toBe(3)
            ->and($fromPaste->status)->toBe(GuestImportStatus::Done)->and($fromPaste->people_created)->toBe(2)
            ->and(Person::query()->where('first_name', 'Collé2')->exists())->toBeTrue();
    });

    it('refuses an xlsx formula as an unsafe cell, never evaluating it', function (): void {
        $xlsx = Fixtures::xlsx([IMPORT_HEADER, ['Marie', 'Martin', '', '', '', '']], ['A3' => '=HYPERLINK("http://evil.test","x")', 'B3' => 'Dupont']);

        $import = runImport($xlsx);

        expect($import->people_created)->toBe(1)
            ->and($import->problems)->toBe([['row' => 3, 'reason' => 'unsafe_cell']]);
    });

    it('rejects a booby-trapped file at staging, writing nothing', function (string $trap): void {
        $content = match ($trap) {
            'zip bomb' => Fixtures::xlsxWithPadding(Fixtures::xlsx(guestRows(2)), 40 * 1024 * 1024),
            'xxe' => Fixtures::xlsxWithPart(Fixtures::xlsx(guestRows(2)), 'xl/sharedStrings.xml', '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><sst><si><t>&xxe;</t></si></sst>'),
            'binary' => "%PDF-1.7\0\0",
            'too big' => str_repeat('a;', 2_000_000),
        };

        expect(fn () => app(StageGuestImport::class)(Membership::factory()->create()->user, $content))->toThrow(UnreadableSpreadsheet::class)
            ->and(GuestImport::query()->count())->toBe(0);
    })->with(['zip bomb', 'xxe', 'binary', 'too big']);

    it('keeps one staged import per account and purges stale ones', function (): void {
        $user = Membership::factory()->create()->user;
        $first = app(StageGuestImport::class)($user, csvOf(guestRows(1)));
        $second = app(StageGuestImport::class)($user, csvOf(guestRows(1)));

        expect(GuestImport::query()->whereKey($first)->exists())->toBeFalse()
            ->and(GuestImport::query()->whereKey($second)->exists())->toBeTrue();

        $this->travel(2)->days();
        $other = Membership::factory()->create()->user;
        app(StageGuestImport::class)($other, csvOf(guestRows(1)));

        expect(GuestImport::query()->whereKey($second)->exists())->toBeFalse();
    });

    it('refuses a mapping that does not fit the file, and a second start', function (array $columns): void {
        $user = Membership::factory()->create()->user;
        $id = app(StageGuestImport::class)($user, csvOf(guestRows(2)));

        expect(fn () => app(StartGuestImport::class)($id, ColumnMapping::fromColumns($columns), true))->toThrow(GuestImportNotReady::class)
            ->and(GuestImport::query()->findOrFail($id)->status)->toBe(GuestImportStatus::Staged);
    })->with([
        'no first name' => [['last_name' => 1]],
        'column out of the file' => [['first_name' => 9]],
        'same column twice' => [['first_name' => 0, 'last_name' => 0]],
    ]);

    it('starts once: a second start of the same import is refused', function (): void {
        $import = runImport(csvOf(guestRows(2)));

        expect(fn () => app(StartGuestImport::class)($import->id, standardMapping(), true))->toThrow(GuestImportNotReady::class)
            ->and(Person::query()->count())->toBe(2);
    });

    it('never runs the same import twice, even if its job is delivered again', function (): void {
        $import = runImport(csvOf(guestRows(2)));

        (new ProcessGuestImport($import->id))->handle(app(GuestImportRunner::class));

        expect(Person::query()->count())->toBe(2);
    });

    it('discards an import, but not while its job works', function (): void {
        $user = Membership::factory()->create()->user;
        $id = app(StageGuestImport::class)($user, csvOf(guestRows(1)));
        $busy = GuestImport::query()->findOrFail($id);
        $busy->status = GuestImportStatus::Processing;
        $busy->save();

        expect(fn () => app(DiscardGuestImport::class)($id))->toThrow(GuestImportNotReady::class);

        $busy->status = GuestImportStatus::Done;
        $busy->save();
        app(DiscardGuestImport::class)($id);

        expect(GuestImport::query()->whereKey($id)->exists())->toBeFalse();
    });

    it('does not see, start or discard an import of B from A', function (): void {
        $userB = $this->ab->inB(fn () => Membership::factory()->create()->user);
        $importB = $this->ab->inB(fn () => app(StageGuestImport::class)($userB, csvOf(guestRows(2, 'MarqueurB'))));

        $this->ab->assertBlocked(fn () => app(ShowGuestImportPage::class)($importB), ModelNotFoundException::class);
        $this->ab->assertBlocked(fn () => app(StartGuestImport::class)($importB, standardMapping(), true), ModelNotFoundException::class);
        $this->ab->assertBlocked(fn () => app(DiscardGuestImport::class)($importB), ModelNotFoundException::class);
        $this->ab->attackFromA(fn () => app(ShowGuestImportPage::class)(null));

        expect($this->ab->inB(fn () => GuestImport::query()->findOrFail($importB)->status))->toBe(GuestImportStatus::Staged);
    });

    it('lets a job that carries the wedding of B write only into B', function (): void {
        $userB = $this->ab->inB(fn () => Membership::factory()->create()->user);
        $importB = $this->ab->inB(function () use ($userB): string {
            $id = app(StageGuestImport::class)($userB, csvOf(guestRows(2)));
            app(StartGuestImport::class)($id, standardMapping(), true);

            return $id;
        });

        expect($this->ab->inB(fn () => Person::query()->count()))->toBe(2)
            ->and($this->ab->inB(fn () => GuestImport::query()->findOrFail($importB)->status))->toBe(GuestImportStatus::Done)
            ->and(Person::query()->count())->toBe(0);
    });
});

describe('the guest cap (m58, m60)', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
    });

    it('refuses, before starting, a file that cannot fit, and keeps the import staged', function (): void {
        config(['guests.max_people' => 3]);
        $user = Membership::factory()->create()->user;
        $id = app(StageGuestImport::class)($user, csvOf(guestRows(4)));

        expect(fn () => app(StartGuestImport::class)($id, standardMapping(), true))->toThrow(GuestLimitReached::class)
            ->and(GuestImport::query()->findOrFail($id)->status)->toBe(GuestImportStatus::Staged);
    });

    it('fails a killed import and erases its file, headers and preview (A2)', function (): void {
        $user = Membership::factory()->create()->user;
        $id = app(StageGuestImport::class)($user, csvOf(guestRows(3)));
        $import = GuestImport::query()->findOrFail($id);
        $import->status = GuestImportStatus::Processing;
        $import->save();
        $job = new ProcessGuestImport($id);

        $job->failed(new RuntimeException('timeout'));

        $import = GuestImport::query()->findOrFail($id);

        expect($import->status)->toBe(GuestImportStatus::Failed)
            ->and($import->failure_reason)->toBe('unexpected')
            ->and($import->payload)->toBeNull()
            ->and($import->headers)->toBeNull()
            ->and($import->preview)->toBeNull();
    });

    it('writes nothing at all when the cap is reached by the time the job runs', function (): void {
        config(['guests.max_people' => 5]);
        $user = Membership::factory()->create()->user;
        $id = app(StageGuestImport::class)($user, csvOf(guestRows(4)));

        // Le solde baisse entre l'envoi et le traitement (une autre création) : le job refait le contrôle.
        Person::factory()->count(3)->create();
        $import = GuestImport::query()->findOrFail($id);
        $import->status = GuestImportStatus::Queued;
        $import->save();
        (new ProcessGuestImport($id))->handle(app(GuestImportRunner::class));

        $import = GuestImport::query()->findOrFail($id);

        expect($import->status)->toBe(GuestImportStatus::Failed)
            ->and($import->failure_reason)->toBe('limit_reached')
            ->and($import->payload)->toBeNull()
            ->and(Person::query()->count())->toBe(3)
            ->and(Household::query()->count())->toBe(3); // the three households of the factory people, none from the import
    });

    it('lets two imports share the remaining room, the second one failing whole', function (): void {
        config(['guests.max_people' => 6]);

        $first = runImport(csvOf(guestRows(4, 'Premier')));
        $user = Membership::factory()->create()->user;
        $id = app(StageGuestImport::class)($user, csvOf(guestRows(4, 'Second')));
        Person::factory()->count(2)->create();
        $second = GuestImport::query()->findOrFail($id);
        $second->status = GuestImportStatus::Queued;
        $second->save();
        (new ProcessGuestImport($id))->handle(app(GuestImportRunner::class));

        expect($first->status)->toBe(GuestImportStatus::Done)
            ->and(GuestImport::query()->findOrFail($id)->failure_reason)->toBe('limit_reached')
            ->and(Person::query()->count())->toBe(6);
    });

    it('counts the cap per wedding: the people of B take no room in A', function (): void {
        config(['guests.max_people' => 4]);
        $this->ab->inB(fn () => Person::factory()->count(4)->create());

        $import = runImport(csvOf(guestRows(4)));

        expect($import->status)->toBe(GuestImportStatus::Done)->and(Person::query()->count())->toBe(4);
    });

    it('imports under the advisory lock of its wedding', function (): void {
        $weddingId = $this->ab->a->id;
        $seen = [];
        Household::creating(function () use (&$seen, $weddingId): void {
            $seen[] = AdvisoryLock::isFree($weddingId, 'guests');
        });

        runImport(csvOf(guestRows(2)));

        expect($seen)->not->toBe([])->and(array_unique($seen))->toBe([false]);
    })->skip(fn (): bool => DB::connection()->getDriverName() !== 'pgsql', 'The advisory lock needs PostgreSQL (make test-pg).');
});

describe('performance', function (): void {
    it('imports 150 rows in under 10 seconds, from a csv file and from an xlsx file', function (string $format): void {
        TenantAB::fresh()->actAsA();
        $rows = guestRows(150);
        $content = $format === 'csv' ? csvOf($rows) : Fixtures::xlsx($rows);

        $start = hrtime(true);
        $import = runImport($content);
        $seconds = (hrtime(true) - $start) / 1e9;

        expect($import->status)->toBe(GuestImportStatus::Done)
            ->and($import->people_created)->toBe(150)
            ->and($seconds)->toBeLessThan(10.0);
    })->with(['csv', 'xlsx']);
});

describe('routes', function (): void {
    beforeEach(function (): void {
        $this->withoutVite();
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
        $this->user = Membership::factory()->create()->user;
        $this->ab->actAsA();
    });

    function importProps(mixed $test, User $user, string $url): array
    {
        return $test->actingAs($user)
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/'))])
            ->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('props');
    }

    it('shows the upload step with the limits, and the staged import when asked', function (): void {
        $empty = importProps($this, $this->user, importUrl('alpha'));

        expect($empty['importPage']['current'])->toBeNull()
            ->and($empty['importPage']['maxBytes'])->toBe(2_097_152)
            ->and($empty['importPage']['maxRows'])->toBe(2000)
            ->and($empty['importPage']['remainingSlots'])->toBe(2000);

        $this->ab->actAsA();
        $id = app(StageGuestImport::class)($this->user, csvOf(guestRows(7)));
        $staged = importProps($this, $this->user, importUrl('alpha', '', '?import='.$id))['importPage']['current'];

        expect($staged['status'])->toBe('staged')
            ->and($staged['preview'])->toHaveCount(5)
            ->and(array_keys($staged))->toBe(['id', 'status', 'rowCount', 'hasHeader', 'headers', 'preview', 'mapping', 'householdsCreated', 'peopleCreated', 'rowsSkipped', 'problems', 'failureReason']);
    });

    it('takes a file, then the mapping, and ends on the result', function (): void {
        $file = UploadedFile::fake()->createWithContent('invites.csv', csvOf(guestRows(10)));

        $response = $this->actingAs($this->user)->post(importUrl('alpha'), ['file' => $file]);
        $this->ab->actAsA();
        $import = GuestImport::query()->firstOrFail();

        $response->assertRedirect(importUrl('alpha', '', '?import='.$import->id));

        $this->actingAs($this->user)->post(importUrl('alpha', '/'.$import->id), ['has_header' => true, 'mapping' => ['first_name' => 0, 'last_name' => 1, 'household' => 2, 'kind' => 3, 'email' => 4, 'phone' => 5, 'address' => null]])
            ->assertRedirect(importUrl('alpha', '', '?import='.$import->id));

        $this->ab->actAsA();
        $done = importProps($this, $this->user, importUrl('alpha', '', '?import='.$import->id))['importPage']['current'];

        $this->ab->actAsA();

        expect($done['status'])->toBe('done')
            ->and($done['peopleCreated'])->toBe(10)
            ->and($done['householdsCreated'])->toBe(5)
            ->and($done['headers'])->toBe([])
            ->and(Person::query()->count())->toBe(10);
    });

    it('takes pasted text too', function (): void {
        $this->actingAs($this->user)->post(importUrl('alpha'), ['text' => csvOf(guestRows(3), "\t")])->assertRedirect();
        $this->ab->actAsA();

        expect(GuestImport::query()->firstOrFail()->row_count)->toBe(4);
    });

    it('refuses a booby-trapped or unreadable upload with a message on the field, keeping nothing', function (string $content, string $field): void {
        $payload = $field === 'file' ? ['file' => UploadedFile::fake()->createWithContent('x.xlsx', $content)] : ['text' => $content];

        $this->actingAs($this->user)->post(importUrl('alpha'), $payload)->assertSessionHasErrors($field);
        $this->ab->actAsA();

        expect(GuestImport::query()->count())->toBe(0);
    })->with([
        'zip bomb' => [fn () => Fixtures::xlsxWithPadding(Fixtures::xlsx(guestRows(2)), 40 * 1024 * 1024), 'file'],
        'xxe' => [fn () => Fixtures::xlsxWithPart(Fixtures::xlsx(guestRows(2)), 'xl/workbook.xml', '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "b">]><workbook/>'), 'file'],
        'a pdf' => ["%PDF-1.7\0\0", 'file'],
        'empty text' => ["\n\n", 'text'],
    ]);

    it('refuses a file over the size limit and a request with neither file nor text', function (): void {
        config(['guests.import.max_bytes' => 1024]);

        $this->actingAs($this->user)->post(importUrl('alpha'), ['file' => UploadedFile::fake()->createWithContent('big.csv', str_repeat('a;b;c'."\n", 1000))])->assertSessionHasErrors('file');
        $this->actingAs($this->user)->post(importUrl('alpha'), [])->assertSessionHasErrors(['file', 'text']);
    });

    it('validates the mapping', function (array $mapping): void {
        $id = app(StageGuestImport::class)($this->user, csvOf(guestRows(2)));

        $this->actingAs($this->user)->post(importUrl('alpha', '/'.$id), ['has_header' => true, 'mapping' => $mapping])->assertSessionHasErrors();
        $this->ab->actAsA();

        expect(GuestImport::query()->findOrFail($id)->status)->toBe(GuestImportStatus::Staged);
    })->with([
        'no first name' => [['last_name' => 1]],
        'text instead of a column' => [['first_name' => 'a']],
        'column beyond the file' => [['first_name' => 12]],
        'the same column twice' => [['first_name' => 0, 'last_name' => 0]],
    ]);

    it('reports the guest cap as a validation error on the mapping', function (): void {
        config(['guests.max_people' => 1]);
        $id = app(StageGuestImport::class)($this->user, csvOf(guestRows(3)));

        $this->actingAs($this->user)->post(importUrl('alpha', '/'.$id), ['has_header' => true, 'mapping' => ['first_name' => 0]])->assertSessionHasErrors('mapping');
    });

    it('answers 409 to a second start, and discards an import', function (): void {
        $id = app(StageGuestImport::class)($this->user, csvOf(guestRows(2)));
        $body = ['has_header' => true, 'mapping' => ['first_name' => 0]];

        $this->actingAs($this->user)->post(importUrl('alpha', '/'.$id), $body)->assertRedirect();
        $this->actingAs($this->user)->post(importUrl('alpha', '/'.$id), $body)->assertStatus(409);
        $this->actingAs($this->user)->delete(importUrl('alpha', '/'.$id))->assertRedirect(importUrl('alpha'));
        $this->ab->actAsA();

        expect(GuestImport::query()->count())->toBe(0);
    });

    it('answers 404 for a malformed or unknown import identifier, never 403', function (string $path): void {
        $this->actingAs($this->user)->get(importUrl('alpha', '', $path))->assertNotFound();
    })->with(['?import=not-a-uuid', '?import=00000000-0000-7000-8000-000000000000', '?import[]=x']);

    it('does not open, start or discard an import of B over HTTP, nor leak it in the page', function (): void {
        $userB = $this->ab->inB(fn () => Membership::factory()->create()->user);
        $importB = $this->ab->inB(fn () => app(StageGuestImport::class)($userB, csvOf(guestRows(3, 'MarqueurB'))));
        $this->ab->actAsA();
        $this->actingAs($this->user);
        $body = ['has_header' => true, 'mapping' => ['first_name' => 0]];

        $this->ab->attackOverHttp(fn () => $this->get(importUrl('alpha', '', '?import='.$importB)), expectedStatus: 404);
        $this->ab->attackOverHttp(fn () => $this->post(importUrl('alpha', '/'.$importB), $body), expectedStatus: 404);
        $this->ab->attackOverHttp(fn () => $this->delete(importUrl('alpha', '/'.$importB)), expectedStatus: 404);
        $this->ab->attackOverHttp(fn () => $this->get(importUrl('alpha')));
        $this->ab->attackOverHttp(fn () => $this->get(importUrl('bravo')), expectedStatus: 404);

        expect($this->ab->inB(fn () => GuestImport::query()->findOrFail($importB)->status))->toBe(GuestImportStatus::Staged);
    });

    it('rate limits the import writes per account and per wedding (A3)', function (): void {
        $unknown = '00000000-0000-7000-8000-000000000000';
        $other = Membership::factory()->create()->user;
        $sameUserInB = $this->ab->inB(fn () => Membership::factory()->create(['user_id' => $this->user->id])->user);
        $this->ab->actAsA();

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->actingAs($this->user)->delete(importUrl('alpha', '/'.$unknown))->assertNotFound();
        }

        $this->actingAs($this->user)->delete(importUrl('alpha', '/'.$unknown))->assertStatus(429);
        $this->actingAs($this->user)->post(importUrl('alpha'), ['text' => 'a'])->assertStatus(429);
        $this->actingAs($other)->delete(importUrl('alpha', '/'.$unknown))->assertNotFound();
        $this->actingAs($sameUserInB)->delete(importUrl('bravo', '/'.$unknown))->assertNotFound();
        $this->actingAs($this->user)->get(importUrl('alpha'))->assertOk();
    });

    it('carries can:guests.edit on every route of the import', function (): void {
        $routes = app('router')->getRoutes();

        foreach (['wedding.guests.import', 'wedding.guests.import.stage', 'wedding.guests.import.start', 'wedding.guests.import.discard'] as $name) {
            expect($routes->getByName($name)?->gatherMiddleware())->toContain('can:guests.edit');
        }
    });

    it('refuses everything with 403 without guests.edit, and hides the routes from visitors and strangers', function (): void {
        $id = app(StageGuestImport::class)($this->user, csvOf(guestRows(2)));
        $stranger = User::factory()->create();

        $this->post(importUrl('alpha'), ['text' => 'a'])->assertRedirect();
        $this->actingAs($stranger)->get(importUrl('alpha'))->assertNotFound();

        Gate::define('guests.edit', fn (): bool => false);

        $this->actingAs($this->user)->get(importUrl('alpha'))->assertForbidden();
        $this->actingAs($this->user)->post(importUrl('alpha'), ['text' => csvOf(guestRows(1))])->assertForbidden();
        $this->actingAs($this->user)->post(importUrl('alpha', '/'.$id), ['has_header' => true, 'mapping' => ['first_name' => 0]])->assertForbidden();
        $this->actingAs($this->user)->delete(importUrl('alpha', '/'.$id))->assertForbidden();
        $this->ab->actAsA();

        expect(GuestImport::query()->count())->toBe(1)->and(Person::query()->count())->toBe(0);
    });

    it('does not keep the pasted text or the file in the session after an error', function (): void {
        config(['guests.import.max_bytes' => 10]);

        $this->actingAs($this->user)->post(importUrl('alpha'), ['text' => "=cmd();x\n=cmd();y\n"])->assertSessionHasErrors('text');

        expect(session()->getOldInput())->not->toHaveKey('text')->not->toHaveKey('file');
    });
});

describe('household address import (57a)', function (): void {
    it('imports the address into the household and keeps it inside the wedding (S5)', function (): void {
        $ab = TenantAB::fresh();
        $ab->actAsA();
        $ab->seed(fn (string $label) => Household::query()->create(['name' => 'Foyer '.$label, 'address' => 'Adresse '.$label]));

        $import = runImport(csvOf([['Prénom', 'Foyer', 'Adresse'], ['Marie', 'Famille Martin', 'Rue du Lac 4, 1800 Vevey'], ['Paul', 'Famille Martin', '']]), new ColumnMapping(0, null, 1, null, null, null, 2));

        expect($import->status)->toBe(GuestImportStatus::Done)
            ->and(Household::query()->where('name', 'Famille Martin')->firstOrFail()->address)->toBe('Rue du Lac 4, 1800 Vevey')
            ->and(Household::query()->pluck('address')->sort()->values()->all())->toBe(['Adresse A', 'Rue du Lac 4, 1800 Vevey']);

        $ab->attackFromA(fn (TenantAB $ab) => Household::query()->get(['id', 'name', 'address']));
    });

    it('guesses the address column when staging a file', function (): void {
        TenantAB::fresh()->actAsA();
        $user = Membership::factory()->create()->user;
        $id = app(StageGuestImport::class)($user, csvOf([['Prénom', 'Adresse', 'Adresse e-mail'], ['Marie', 'Rue 1', 'm@example.test']]));

        $mapping = app(ShowGuestImportPage::class)($id)->current?->mapping;

        expect($mapping?->address)->toBe(1)->and($mapping?->email)->toBe(2);
    });
});
