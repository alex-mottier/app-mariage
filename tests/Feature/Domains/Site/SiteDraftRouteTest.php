<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Site\Internal\SitePage;
use App\Support\Blocks\BlockValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 39a1 : `PUT /w/{wedding}/site/pages/{page}` enregistre le brouillon. `site.edit` (S9), mariage de l'URL seulement (S5, A/B),
 * document validé par le serveur (422), plafond du nombre de blocs.
 */

function sitePageUrl(string $slug, string $page = 'home'): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/site/pages/'.$page;
}

function putDraft(mixed $test, string $url, string $json): TestResponse
{
    return $test->call('PUT', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $json);
}

/** @param  list<array<string, mixed>>  $blocks */
function siteDocument(array $blocks): string
{
    $audience = ['kind' => 'public', 'groups' => []];
    $section = fn (string $id, array $column): array => [
        'type' => 'section',
        'props' => [
            'id' => $id, 'enabled' => true, 'audience' => $audience, 'reveal' => 'none', 'name' => '', 'layout' => '1', 'gap' => 'md',
            'spaceBefore' => 'md', 'spaceAfter' => 'md', 'background' => 'none', 'width' => 'centered', 'mobileOrder' => 'normal',
            'column1' => $column, 'column2' => [], 'column3' => [], 'column4' => [],
        ],
    ];

    return (string) json_encode(['fr' => ['root' => ['props' => new stdClass], 'content' => [$section('section-1', $blocks)], 'zones' => new stdClass]]);
}

function welcomeBlock(string $id, string $title = 'Notre mariage'): array
{
    return ['type' => 'accueil', 'props' => ['id' => $id, 'enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []], 'reveal' => 'none', 'title' => $title, 'subtitle' => '']];
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    $this->ab->actAsA();
});

it('saves the draft of the wedding in the URL and answers 204', function (): void {
    putDraft($this->actingAs($this->user), sitePageUrl('alpha'), siteDocument([welcomeBlock('accueil-1')]))->assertNoContent();

    $page = $this->ab->inA(fn () => SitePage::query()->where('slug', 'home')->sole());

    expect($page->draft)->toContain('accueil-1')->and($this->ab->inB(fn () => SitePage::query()->count()))->toBe(0);
});

it('answers 422 with paths and rules, never the received value, and keeps the previous draft', function (): void {
    $this->actingAs($this->user);
    putDraft($this, sitePageUrl('alpha'), siteDocument([welcomeBlock('accueil-1', 'Gardé')]))->assertNoContent();

    $broken = str_replace('"enabled":true', '"enabled":"secret-value"', siteDocument([welcomeBlock('accueil-1')]));
    $response = putDraft($this, sitePageUrl('alpha'), $broken)->assertUnprocessable()->assertJsonValidationErrors('document');

    expect($response->getContent())->not->toContain('secret-value')
        ->and($this->ab->inA(fn () => SitePage::query()->sole()->draft))->toContain('Gardé');

    putDraft($this, sitePageUrl('alpha'), 'not json')->assertUnprocessable();
    putDraft($this, sitePageUrl('alpha'), '[]')->assertUnprocessable();
    $this->call('PUT', sitePageUrl('alpha'), [], [], [], ['HTTP_ACCEPT' => 'application/json'], siteDocument([]))->assertUnprocessable();
});

it('refuses an oversized body', function (): void {
    putDraft($this->actingAs($this->user), sitePageUrl('alpha'), str_repeat(' ', 500_001))->assertUnprocessable();
});

it('answers 404 to a malformed page slug', function (): void {
    putDraft($this->actingAs($this->user), sitePageUrl('alpha', 'Bad_Slug'), siteDocument([]))->assertNotFound();
});

it('answers 404, not 500, to a page slug longer than the column (m462)', function (): void {
    putDraft($this->actingAs($this->user), sitePageUrl('alpha', str_repeat('a', 65)), siteDocument([]))->assertNotFound();
    putDraft($this->actingAs($this->user), sitePageUrl('alpha', str_repeat('a', 64)), siteDocument([]))->assertNoContent();
});

it('accepts a page at the block ceiling and refuses one above it', function (): void {
    $this->actingAs($this->user);
    $max = BlockValidator::MAX_BLOCKS_PER_PAGE;

    // 1 section + (max - 1) blocs de contenu, par colonnes de 50 au plus : on les répartit dans des sections.
    $build = function (int $total): string {
        $sections = [];
        $left = $total;
        $n = 0;

        while ($left > 0) {
            $n++;
            $take = min($left - 1, 49);
            $column = [];

            for ($i = 0; $i < $take; $i++) {
                $column[] = welcomeBlock("b-{$n}-{$i}");
            }

            $section = json_decode(siteDocument($column), true)['fr']['content'][0];
            $section['props']['id'] = "s-{$n}";
            $sections[] = $section;
            $left -= $take + 1;
        }

        return (string) json_encode(['fr' => ['root' => ['props' => new stdClass], 'content' => $sections, 'zones' => new stdClass]]);
    };

    putDraft($this, sitePageUrl('alpha'), $build($max))->assertNoContent();
    putDraft($this, sitePageUrl('alpha', 'other'), $build($max + 1))->assertUnprocessable();

    expect($this->ab->inA(fn () => SitePage::query()->where('slug', 'other')->count()))->toBe(0);
});

it('answers 403 without site.edit and writes nothing', function (): void {
    Gate::define('site.edit', fn (): bool => false);

    putDraft($this->actingAs($this->user), sitePageUrl('alpha'), siteDocument([welcomeBlock('accueil-1')]))->assertForbidden();

    expect($this->ab->inA(fn () => SitePage::query()->count()))->toBe(0);
});

it('is hidden from a visitor', function (): void {
    putDraft($this, sitePageUrl('alpha'), siteDocument([]))->assertUnauthorized();
});

it('does not let an account of B write in A, and leaves B intact', function (): void {
    $this->ab->seed(fn (string $label) => SitePage::factory()->create(['slug' => 'home']));
    $before = $this->ab->inB(fn () => SitePage::query()->sole()->draft);

    $intruder = $this->ab->inB(fn () => Membership::factory()->create()->user);

    putDraft($this->actingAs($intruder), sitePageUrl('alpha'), siteDocument([welcomeBlock('piratage')]))->assertNotFound();

    expect($this->ab->inA(fn () => SitePage::query()->sole()->draft))->not->toContain('piratage')
        ->and($this->ab->inB(fn () => SitePage::query()->sole()->draft))->toBe($before);

    // Le même compte écrit dans son propre mariage : B reçoit le brouillon, A n'a que le sien.
    putDraft($this->actingAs($intruder), sitePageUrl('bravo'), siteDocument([welcomeBlock('chez-b')]))->assertNoContent();
    expect($this->ab->inB(fn () => SitePage::query()->sole()->draft))->toContain('chez-b')
        ->and($this->ab->inA(fn () => SitePage::query()->sole()->draft))->not->toContain('chez-b');
});

it('is limited by the write throttle and requires site.edit on the route', function (): void {
    $route = app('router')->getRoutes()->match(Request::create(sitePageUrl('alpha'), 'PUT'));

    expect($route->gatherMiddleware())->toContain('can:site.edit')->toContain('throttle:guests-write');
});

it('names the field that is too long in a French message and accepts escaped characters up to the visible ceiling', function (): void {
    $this->actingAs($this->user);
    $texte = fn (string $body): array => ['type' => 'texte', 'props' => ['id' => 'texte-1', 'enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []], 'reveal' => 'none', 'body' => $body, 'align' => 'left']];

    putDraft($this, sitePageUrl('alpha'), siteDocument([$texte(str_repeat('&', 4500))]))->assertNoContent();

    $response = putDraft($this, sitePageUrl('alpha'), siteDocument([$texte(str_repeat('a', 5001))]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['document', 'document_fields']);

    expect($response->json('errors.document_fields.0'))->toContain('/fr/content/0/props/column1/0/props/body')->toContain('longueur maximale')
        ->and($response->getContent())->not->toContain('aaaa');
});
