<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Domains\Site\Internal\SitePage;
use App\Domains\Site\Public\Actions\SaveSiteDraft;
use App\Support\Blocks\BlockSchema;
use App\Support\Blocks\InvalidSiteDocument;
use App\Support\Blocks\RichTextSanitizer;
use App\Support\Tenancy\WeddingContext;

/*
 * Tâche 37a (S4) : les champs de texte riche (`x-widget: richtext`) sont assainis côté serveur avant l'enregistrement,
 * avec une liste blanche de balises ; `\u0000` est refusé (422, pas 500 en JSONB).
 */

/** Un document avec un bloc texte, un bloc infos (texte riche dans une liste) et un bloc titre (texte simple). */
function richDocumentJson(string $body, string $itemText = 'ok', string $title = 'Titre'): string
{
    $common = ['enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []], 'reveal' => 'none'];

    return (string) json_encode([
        'fr' => [
            'root' => ['props' => new stdClass],
            'content' => [[
                'type' => 'section',
                'props' => [
                    'id' => 's1', ...$common, 'name' => '', 'layout' => '1', 'gap' => 'md', 'spaceBefore' => 'md', 'spaceAfter' => 'md',
                    'background' => 'none', 'width' => 'centered', 'mobileOrder' => 'normal',
                    'column1' => [
                        ['type' => 'texte', 'props' => ['id' => 't1', ...$common, 'body' => $body, 'align' => 'left']],
                        ['type' => 'infos', 'props' => ['id' => 'i1', ...$common, 'title' => $title, 'items' => [['label' => 'Parking', 'text' => $itemText]]]],
                    ],
                    'column2' => [], 'column3' => [], 'column4' => [],
                ],
            ]],
            'zones' => new stdClass,
        ],
    ], JSON_UNESCAPED_UNICODE);
}

/** @return array{texte: string, item: string, title: string} ce que la base a gardé */
function savedRichFields(string $json): array
{
    $wedding = Wedding::factory()->create();

    return app(WeddingContext::class)->run($wedding, function () use ($json): array {
        app(SaveSiteDraft::class)('home', $json);
        $column = json_decode((string) SitePage::query()->where('slug', 'home')->value('draft'), false)->fr->content[0]->props->column1;

        return ['texte' => $column[0]->props->body, 'item' => $column[1]->props->items[0]->text, 'title' => $column[1]->props->title];
    });
}

it('lists the richtext fields of each block from the generated schema', function (): void {
    $fields = app(BlockSchema::class)->richTextFields();

    expect($fields['texte'])->toBe(['body'])
        ->and($fields['infos'])->toBe(['text'])
        ->and($fields['histoire'])->toBe(['body'])
        ->and($fields['texte-image'])->toBe(['body'])
        ->and($fields['titre'] ?? [])->toBe([]);
});

it('strips scripts, event handlers, styles and unknown tags from rich text', function (string $dirty, string $expected): void {
    expect(app(RichTextSanitizer::class)->sanitize($dirty))->toBe($expected);
})->with([
    'script' => ['<p>Salut</p><script>alert(1)</script>', '<p>Salut</p>'],
    'handler' => ['<p onclick="alert(1)">Salut</p>', '<p>Salut</p>'],
    'img onerror' => ['<img src=x onerror=alert(1)>Salut', 'Salut'],
    'iframe' => ['<iframe src="https://evil.test"></iframe>Salut', 'Salut'],
    'style attribute' => ['<p style="position:fixed">Salut</p>', '<p>Salut</p>'],
    'javascript link' => ['<a href="javascript:alert(1)">clic</a>', '<a>clic</a>'],
    'data link' => ['<a href="data:text/html,x">clic</a>', '<a>clic</a>'],
    'http link' => ['<a href="http://example.test">clic</a>', '<a>clic</a>'],
    'https link keeps href' => ['<a href="https://example.test/a" target="_blank" onclick="x()">clic</a>', '<a href="https://example.test/a">clic</a>'],
    'mailto link' => ['<a href="mailto:a@example.test">écrire</a>', '<a href="mailto:a&#64;example.test">écrire</a>'],
    'allowed tags' => ['<p><strong>a</strong> <em>b</em></p><ul><li>c</li></ul>', '<p><strong>a</strong> <em>b</em></p><ul><li>c</li></ul>'],
    'comment' => ['a<!-- x -->b', 'ab'],
    'svg' => ['<svg onload=alert(1)></svg>Salut', 'Salut'],
]);

it('sanitizes rich text in every richtext field at save, including lists, and leaves other text alone', function (): void {
    $saved = savedRichFields(richDocumentJson('<p>Bonjour</p><script>alert(1)</script>', '<span onclick="x()">Fort</span> <a href="javascript:alert(1)">lien</a>', '<i>Titre</i>'));

    expect($saved['texte'])->toBe('<p>Bonjour</p>')
        ->and($saved['item'])->toBe('Fort <a>lien</a>')
        ->and($saved['title'])->toBe('<i>Titre</i>');
});

it('keeps plain text with an ampersand readable after sanitizing (escaped, never executable)', function (): void {
    expect(savedRichFields(richDocumentJson('Pierre & Marie < 3'))['texte'])->toBe('Pierre &amp; Marie &lt; 3');
});

it('rejects a null byte in a text or a key with a 422-style error, not a database error', function (): void {
    $wedding = Wedding::factory()->create();

    foreach ([richDocumentJson("a\u{0000}b"), richDocumentJson('ok', 'ok', "ti\u{0000}tre")] as $json) {
        expect(fn () => app(WeddingContext::class)->run($wedding, fn () => app(SaveSiteDraft::class)('home', $json)))
            ->toThrow(InvalidSiteDocument::class, 'null byte');
    }

    expect(app(WeddingContext::class)->run($wedding, fn () => SitePage::query()->count()))->toBe(0);
});

it('accepts the literal text backslash-u0000 (an escaped backslash is not a null byte)', function (): void {
    expect(savedRichFields(richDocumentJson('voir \\u0000'))['texte'])->toBe('voir \\u0000');
});

it('counts the visible length of rich text: escaped characters pass under the ceiling, a longer text is refused (m398)', function (): void {
    expect(savedRichFields(richDocumentJson(str_repeat('&', 4500) . str_repeat('<3', 100)))['texte'])->toContain('&amp;');

    $refused = fn (string $body) => fn () => savedRichFields(richDocumentJson($body));

    expect($refused(str_repeat('&', 5001)))->toThrow(InvalidSiteDocument::class)
        ->and($refused(str_repeat('a', 5001)))->toThrow(InvalidSiteDocument::class);

    try {
        savedRichFields(richDocumentJson(str_repeat('a', 5001)));
    } catch (InvalidSiteDocument $e) {
        expect($e->tooLongFields())->toBe(['/fr/content/0/props/column1/0/props/body']);
    }
});
