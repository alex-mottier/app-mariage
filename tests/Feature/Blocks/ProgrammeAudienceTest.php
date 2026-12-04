<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use Illuminate\Testing\TestResponse;
use Tests\Support\Blocks\DemoFixtures;
use Tests\Support\Blocks\DemoSite;

/*
 * Tâche 17 (ADR 005, S8) : le bloc « Programme » sur un site invité. Le filtre d'audience est côté serveur : un bloc
 * refusé n'est ni dans le HTML ni dans `data-page`. Les événements viennent d'un DataProvider (fictif, `DemoSite`, jusqu'aux
 * tâches 24 et 27), toujours dans le mariage du contexte.
 */

beforeEach(function (): void {
    config(['inertia.ssr.enabled' => false]);
    DemoSite::register(app());
    Wedding::factory()->published()->create(['slug' => 'demo']);
    Wedding::factory()->published()->create(['slug' => 'autre']);
});

function programme(string $slug, ?string $foyer): TestResponse
{
    $query = $foyer === null ? '' : '?foyer='.$foyer;

    return test()->get("https://{$slug}.".config('hosts.guest_domain').'/demo/programme'.$query);
}

/** @return array<string, mixed> le JSON de l'attribut `data-page` (ou du script `data-page`), tel que le navigateur le lit */
function dataPage(TestResponse $response): array
{
    preg_match('#<script[^>]*data-page="app"[^>]*>(.*?)</script>#s', $response->getContent(), $match);

    return json_decode(html_entity_decode($match[1] ?? ''), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * Les blocs feuilles (hors sections et sous-sections), dans l'ordre du document : ce que le visiteur voit réellement.
 *
 * @param  list<array<string, mixed>>  $blocks
 * @return list<array<string, mixed>>
 */
function leafBlocks(array $blocks): array
{
    $leaves = [];

    foreach ($blocks as $block) {
        if ($block['columns'] === null) {
            $leaves[] = $block;

            continue;
        }

        foreach ($block['columns'] as $column) {
            array_push($leaves, ...leafBlocks($column));
        }
    }

    return $leaves;
}

/** @return list<array<string, mixed>> */
function leaves(TestResponse $response): array
{
    return leafBlocks(dataPage($response)['props']['blocks']);
}

/** @return list<string> */
function blockIds(TestResponse $response): array
{
    return array_column(leaves($response), 'id');
}

it('gives a household only the events it is invited to, from the data provider', function (): void {
    $response = programme('demo', 'foyer-b')->assertOk();
    $programme = leaves($response)[0];

    expect($programme['type'])->toBe('programme')
        ->and(array_column($programme['data']['events'], 'id'))->toBe(['vin-d-honneur', 'diner']);

    $response->assertDontSee('Cérémonie civile')->assertDontSee('Brunch du lendemain');
});

it('removes a block whose audience excludes the household from the HTML and from data-page', function (): void {
    // « Réservé à la famille » est limité au groupe famille : le foyer B (amis) ne le reçoit pas, nulle part.
    $response = programme('demo', 'foyer-b')->assertOk();

    expect(blockIds($response))->toBe(['programme-public', 'texte-sub']);

    $html = $response->getContent();

    expect($html)->not->toContain('Réservé à la famille')
        ->not->toContain('programme-famille')
        ->not->toContain('Section de la famille')
        ->not->toContain(DemoFixtures::GROUP_FAMILY)
        ->not->toContain(DemoFixtures::GROUP_FRIENDS);
});

it('shows the restricted block to a household that belongs to the group', function (): void {
    expect(blockIds(programme('demo', 'foyer-a')->assertOk()))->toBe(['programme-public', 'programme-famille', 'texte-sub', 'programme-section-famille']);
});

it('shows an anonymous visitor only the public blocks, with no events', function (): void {
    $response = programme('demo', null)->assertOk();
    $blocks = leaves($response);

    expect(array_column($blocks, 'id'))->toBe(['programme-public', 'texte-sub'])
        ->and($blocks[0]['data']['events'])->toBe([]);
});

it('never sends a disabled block, nor the enabled and audience fields, to the browser', function (): void {
    $html = programme('demo', 'foyer-a')->assertOk()->getContent();
    $tree = dataPage(programme('demo', 'foyer-a'))['props']['blocks'];

    expect($html)->not->toContain('Brouillon désactivé')
        ->and($html)->not->toContain('programme-brouillon')
        ->and($html)->not->toContain('programme-section-cachee')
        ->and($html)->not->toContain('Section désactivée')
        ->and(array_column($tree, 'id'))->toBe(['s-main', 's-famille']);

    $check = function (array $blocks) use (&$check): void {
        foreach ($blocks as $block) {
            expect($block['props'])->not->toHaveKeys(['enabled', 'audience', 'column1', 'column2', 'column3', 'column4']);

            foreach ($block['columns'] ?? [] as $column) {
                $check($column);
            }
        }
    };
    $check($tree);
});

it('sends no internal field of a section or sub-section, only what the view reads (S8)', function (): void {
    $tree = dataPage(programme('demo', 'foyer-a'))['props']['blocks'];
    $read = ['id', 'layout', 'gap', 'spaceBefore', 'spaceAfter', 'background', 'backgroundMedia', 'width', 'mobileOrder', 'reveal'];
    $seen = 0;

    $check = function (array $blocks) use (&$check, &$seen, $read): void {
        foreach ($blocks as $block) {
            if ($block['columns'] === null) {
                continue;
            }

            $seen++;
            expect($block['props'])->not->toHaveKey('name')
                ->and(array_diff(array_keys($block['props']), $read))->toBe([]);

            foreach ($block['columns'] as $column) {
                $check($column);
            }
        }
    };
    $check($tree);

    expect($seen)->toBeGreaterThanOrEqual(3);
    expect(json_encode($tree))->not->toContain('"Famille"');
});

it('does not give a household of another wedding anything, and leaks nothing of that wedding', function (): void {
    // `foyer-x` existe dans le mariage « autre » : sur « demo », c'est un foyer inconnu, donc un visiteur anonyme.
    $response = programme('demo', 'foyer-x')->assertOk();
    $blocks = leaves($response);

    expect(array_column($blocks, 'id'))->toBe(['programme-public', 'texte-sub'])
        ->and($blocks[0]['data']['events'])->toBe([]);

    $response->assertDontSee('Évènement secret des autres')->assertDontSee('Lieu des autres');
});

it('serves the other wedding its own data, and none of the first wedding', function (): void {
    $response = programme('autre', 'foyer-x')->assertOk();
    $events = leaves($response)[0]['data']['events'];

    expect(array_column($events, 'id'))->toBe(['secret']);

    $response->assertDontSee('Cérémonie civile')->assertDontSee('Domaine des Vignes');
    // Un foyer du premier mariage est inconnu du second.
    expect(leaves(programme('autre', 'foyer-a'))[0]['data']['events'])->toBe([]);
});

it('is never cacheable, since the page is personalised (S8)', function (): void {
    programme('demo', 'foyer-a')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
});

it('puts no third-party URL in the page', function (): void {
    $html = programme('demo', 'foyer-a')->assertOk()->getContent();
    preg_match_all('#(?:src|href)="(https?://[^"]+)"#', $html, $urls);

    $allowed = [config('hosts.guest_domain'), 'openstreetmap.org', parse_url((string) config('app.url'), PHP_URL_HOST), 'localhost', '[::1]'];

    foreach ($urls[1] as $url) {
        expect(collect($allowed)->contains(fn ($host) => $host !== null && str_contains($url, (string) $host)))->toBeTrue("third-party URL: {$url}");
    }
});
