<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Domains\Site\Internal\SitePage;
use App\Domains\Site\Public\Actions\SaveSiteDraft;
use App\Domains\Site\Public\Queries\ReadSiteDraft;
use App\Support\Blocks\BlockSchema;
use App\Support\Blocks\InvalidSiteDocument;
use App\Support\Blocks\UnsupportedSchemaVersion;
use App\Support\Tenancy\WeddingContext;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 36 : le brouillon du site d'un mariage (`site_pages.draft`, JSONB) et sa `schema_version`. L'écriture passe par
 * `BlockValidator` ; la lecture rend un objet (jamais un tableau : `{}` ne doit pas devenir `[]`) remis à la version courante.
 */

function draftJson(string $title = 'Notre mariage'): string
{
    return (string) json_encode([
        'fr' => [
            'root' => ['props' => new stdClass],
            'content' => [[
                'type' => 'section',
                'props' => [
                    'id' => 'section-1', 'enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []], 'reveal' => 'none',
                    'name' => '', 'layout' => '1', 'gap' => 'md', 'spaceBefore' => 'md', 'spaceAfter' => 'md', 'background' => 'none',
                    'width' => 'centered', 'mobileOrder' => 'normal',
                    'column1' => [[
                        'type' => 'accueil',
                        'props' => ['id' => 'accueil-1', 'enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []], 'reveal' => 'none', 'title' => $title, 'subtitle' => ''],
                    ]],
                    'column2' => [], 'column3' => [], 'column4' => [],
                ],
            ]],
            'zones' => new stdClass,
        ],
    ]);
}

beforeEach(function (): void {
    $this->wedding = Wedding::factory()->create(['slug' => 'demo']);
});

it('stores a valid draft with the schema version, and reads it back as objects', function (): void {
    app(WeddingContext::class)->run($this->wedding, function (): void {
        app(SaveSiteDraft::class)('home', draftJson());

        $page = SitePage::query()->where('slug', 'home')->sole();
        $document = app(ReadSiteDraft::class)('home');

        expect($page->schema_version)->toBe(app(BlockSchema::class)->version())
            ->and($document)->toBeInstanceOf(stdClass::class)
            ->and($document->fr->content[0]->props->column1[0]->props->title)->toBe('Notre mariage')
            ->and($document->fr->zones)->toBeInstanceOf(stdClass::class);
    });
});

it('replaces the draft of the same page instead of adding a second one', function (): void {
    app(WeddingContext::class)->run($this->wedding, function (): void {
        app(SaveSiteDraft::class)('home', draftJson('Un'));
        app(SaveSiteDraft::class)('home', draftJson('Deux'));

        expect(SitePage::query()->count())->toBe(1)
            ->and(app(ReadSiteDraft::class)('home')->fr->content[0]->props->column1[0]->props->title)->toBe('Deux');
    });
});

it('refuses an invalid draft and keeps the previous one', function (): void {
    app(WeddingContext::class)->run($this->wedding, function (): void {
        app(SaveSiteDraft::class)('home', draftJson('Gardé'));

        $broken = str_replace('"enabled":true', '"enabled":"oui"', draftJson());

        expect(fn () => app(SaveSiteDraft::class)('home', $broken))->toThrow(InvalidSiteDocument::class)
            ->and(app(ReadSiteDraft::class)('home')->fr->content[0]->props->column1[0]->props->title)->toBe('Gardé');
    });
});

it('refuses a draft that is not an object, an oversized one and a bad page slug', function (): void {
    app(WeddingContext::class)->run($this->wedding, function (): void {
        expect(fn () => app(SaveSiteDraft::class)('home', '[]'))->toThrow(InvalidSiteDocument::class)
            ->and(fn () => app(SaveSiteDraft::class)('home', str_repeat(' ', 600_000).draftJson()))->toThrow(InvalidSiteDocument::class)
            ->and(fn () => app(SaveSiteDraft::class)('../x', draftJson()))->toThrow(InvalidArgumentException::class)
            ->and(SitePage::query()->count())->toBe(0);
    });
});

it('answers null for a page that does not exist', function (): void {
    app(WeddingContext::class)->run($this->wedding, function (): void {
        expect(app(ReadSiteDraft::class)('home'))->toBeNull();
    });
});

it('refuses to read a draft stored by a newer schema than the code', function (): void {
    app(WeddingContext::class)->run($this->wedding, function (): void {
        SitePage::factory()->create(['slug' => 'home', 'draft' => draftJson(), 'schema_version' => 99]);

        expect(fn () => app(ReadSiteDraft::class)('home'))->toThrow(UnsupportedSchemaVersion::class);
    });
});

it('refuses to read a stored draft that no longer passes the schema', function (): void {
    app(WeddingContext::class)->run($this->wedding, function (): void {
        SitePage::factory()->create(['slug' => 'home', 'draft' => '{"fr":{"content":[]}}', 'schema_version' => 1]);

        expect(fn () => app(ReadSiteDraft::class)('home'))->toThrow(InvalidSiteDocument::class);
    });
});

it('isolates drafts between weddings: A never reads nor overwrites the draft of B (S5)', function (): void {
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => SitePage::factory()->create(['slug' => 'home', 'draft' => draftJson($label), 'schema_version' => 1]));

    $ab->attackFromA(fn (TenantAB $ab) => app(ReadSiteDraft::class)('home'));
    $ab->attackFromA(fn (TenantAB $ab) => SitePage::query()->get());
    $ab->assertBlocked(fn (TenantAB $ab) => $ab->victims()[0]->update(['schema_version' => 7]));
    $ab->assertBlocked(fn (TenantAB $ab) => $ab->victims()[0]->delete());
});
