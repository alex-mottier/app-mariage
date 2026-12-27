<?php

declare(strict_types=1);

pest()->group('front');

use App\Support\Blocks\BlockSchema;
use App\Support\Blocks\BlockValidator;
use App\Support\Blocks\InvalidSiteDocument;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/*
 * Tâche 17 (ADR 005) : PHP valide le document de site avec le JSON Schema GÉNÉRÉ depuis les définitions Zod (opis/json-schema).
 * Le schéma n'est jamais écrit à la main ; `pnpm blocks:schemas` le régénère et la CI échoue s'il est périmé.
 */

/** @return array<string, mixed> le document de démonstration, modifiable en tableau avant ré-encodage */
function demoDocument(): array
{
    return json_decode((string) file_get_contents(base_path('tests/Fixtures/blocks/demo-site.json')), true, flags: JSON_THROW_ON_ERROR);
}

/** Les erreurs d'un document modifié en tableau ; `zones: {}` est rétabli en objet (le tableau PHP l'a écrasé en `[]`). */
function validate(array $document): array
{
    $decoded = json_decode((string) json_encode($document), false);

    foreach ($decoded as $puckData) {
        $puckData->zones = new stdClass;
    }

    return app(BlockValidator::class)->errors($decoded);
}

/** Modifie le premier bloc feuille du document de démonstration (le bloc programme, dans la colonne 1 de la section 1). */
function withFirstBlock(callable $change): array
{
    $document = demoDocument();
    $change($document['fr']['content'][0]['props']['column1'][0]);

    return $document;
}

it('accepts the demo document', function (): void {
    expect(validate(demoDocument()))->toBe([]);
});

it('rejects an unknown block type', function (): void {
    $document = withFirstBlock(function (array &$block): void {
        $block['type'] = 'carousel';
    });

    expect(validate($document))->not->toBe([]);
});

it('rejects a missing field and an unexpected field', function (): void {
    $missing = withFirstBlock(function (array &$block): void {
        unset($block['props']['title']);
    });
    $extra = withFirstBlock(function (array &$block): void {
        $block['props']['onclick'] = 'alert(1)';
    });

    expect(validate($missing))->not->toBe([])
        ->and(validate($extra))->not->toBe([]);
});

it('rejects a field of the wrong type or length', function (): void {
    $tooLong = withFirstBlock(function (array &$block): void {
        $block['props']['title'] = str_repeat('a', 121);
    });
    $wrongType = withFirstBlock(function (array &$block): void {
        $block['props']['showVenues'] = 'yes';
    });

    expect(validate($tooLong))->not->toBe([])
        ->and(validate($wrongType))->not->toBe([]);
});

it('rejects every URL that is not https or mailto (S4)', function (string $url): void {
    $document = withFirstBlock(function (array &$block) use ($url): void {
        $block['props']['mapUrl'] = $url;
    });

    expect(validate($document))->not->toBe([]);
})->with([
    'javascript' => 'javascript:alert(1)',
    'data' => 'data:text/html;base64,PHNjcmlwdD4=',
    'http' => 'http://example.org',
    'protocol-relative' => '//example.org',
    'uppercase scheme' => 'JAVASCRIPT:alert(1)',
    'trailing newline' => "https://example.org\n",
    'space' => 'https://exa mple.org',
]);

it('accepts https, mailto and an empty URL', function (string $url): void {
    $document = withFirstBlock(function (array &$block) use ($url): void {
        $block['props']['mapUrl'] = $url;
    });

    expect(validate($document))->toBe([]);
})->with(['https' => 'https://example.org/plan?a=1', 'mailto' => 'mailto:nous@example.org', 'empty' => '']);

it('rejects a bad audience: unknown kind, group id that is not a UUID', function (): void {
    $kind = withFirstBlock(function (array &$block): void {
        $block['props']['audience']['kind'] = 'everybody';
    });
    $group = withFirstBlock(function (array &$block): void {
        $block['props']['audience'] = ['kind' => 'groups', 'groups' => [['groupId' => 'not-a-uuid']]];
    });
    $missing = withFirstBlock(function (array &$block): void {
        unset($block['props']['audience']);
    });

    expect(validate($kind))->not->toBe([])
        ->and(validate($group))->not->toBe([])
        ->and(validate($missing))->not->toBe([]);
});

it('requires the fr locale and rejects a non-document', function (): void {
    $validator = app(BlockValidator::class);

    expect(validate(['en' => demoDocument()['fr']]))->not->toBe([])
        ->and($validator->errors(json_decode('[]')))->not->toBe([])
        ->and($validator->errors('text'))->not->toBe([]);
});

it('accepts another locale next to fr, and validates it too', function (): void {
    $document = demoDocument();
    $document['en'] = $document['fr'];

    expect(validate($document))->toBe([]);

    $document['en']['content'][0]['props']['column1'][0]['props']['mapUrl'] = 'javascript:alert(1)';

    expect(validate($document))->not->toBe([]);
});

it('rejects duplicate block ids', function (): void {
    $document = demoDocument();
    $document['fr']['content'][1]['props']['id'] = $document['fr']['content'][0]['props']['id'];

    expect(validate($document))->toContain('/fr/content/1/props/id: duplicate block id');

    // Dans toute l'arborescence : un bloc d'une colonne ne reprend pas l'id d'une section ni d'une sous-section.
    $nested = demoDocument();
    $nested['fr']['content'][0]['props']['column2'][0]['props']['column1'][0]['props']['id'] = 's-main';

    expect(validate($nested))->toContain('/fr/content/0/props/column2/0/props/column1/0/props/id: duplicate block id');
});

it('does not leak the rejected value in its messages', function (): void {
    $document = withFirstBlock(function (array &$block): void {
        $block['props']['mapUrl'] = 'javascript:SECRET-VALUE';
    });

    expect(implode(' ', validate($document)))->not->toContain('SECRET-VALUE');
});

it('throws InvalidSiteDocument with the same errors, and from invalid JSON', function (): void {
    $validator = app(BlockValidator::class);

    expect(fn () => $validator->assertValidJson('{not json'))->toThrow(InvalidSiteDocument::class)
        ->and(fn () => $validator->assertValid(json_decode('{"fr": {}}')))->toThrow(InvalidSiteDocument::class);
});

it('keeps an empty `zones` object distinct from an empty list (why the validator takes objects, not arrays)', function (): void {
    $validator = app(BlockValidator::class);
    $asObjects = json_decode((string) file_get_contents(base_path('tests/Fixtures/blocks/demo-site.json')), false);
    $asArrays = json_decode((string) file_get_contents(base_path('tests/Fixtures/blocks/demo-site.json')), true);

    expect($validator->errors($asObjects))->toBe([])
        // Un tableau PHP associatif ré-encodé écrase `{}` en `[]` : refusé, et c'est voulu (voir BlockValidator).
        ->and($validator->errors(json_decode(json_encode($asArrays), false)))->not->toBe([]);
});

it('exposes the block metadata from the generated schema, including the data provider', function (): void {
    $schema = app(BlockSchema::class);

    expect($schema->version())->toBe(1)
        ->and($schema->blocks())->toBe([
            'accueil' => ['version' => 1, 'dataProvider' => null],
            'bouton' => ['version' => 1, 'dataProvider' => null],
            'espace' => ['version' => 1, 'dataProvider' => null],
            'histoire' => ['version' => 1, 'dataProvider' => null],
            'image' => ['version' => 1, 'dataProvider' => null],
            'infos' => ['version' => 1, 'dataProvider' => null],
            'programme' => ['version' => 1, 'dataProvider' => 'household_events'],
            'repondre' => ['version' => 1, 'dataProvider' => 'rsvp_deadline'],
            'section' => ['version' => 1, 'dataProvider' => null],
            'sous-section' => ['version' => 1, 'dataProvider' => null],
            'texte' => ['version' => 1, 'dataProvider' => null],
            'texte-image' => ['version' => 1, 'dataProvider' => null],
            'titre' => ['version' => 1, 'dataProvider' => null],
        ]);
});

it('has a committed JSON Schema that matches the Zod definitions (the CI check)', function (): void {
    $node = (new ExecutableFinder)->find('node');
    $node !== null || test()->markTestSkipped('node is needed to regenerate the schema');

    $process = new Process([$node, 'scripts/generate-block-schemas.mjs', '--check'], base_path());
    $process->run();

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput().$process->getOutput());
});

/*
 * Tâche 36 : les six blocs du site et la liste fermée des langues. Un contenu valide pour chaque bloc, et un refus pour
 * chacun des défauts attendus du validateur (champ manquant, champ en trop, type inconnu).
 */

/** @return array<string, array{string, array<string, mixed>}> type de bloc et props propres (hors id, enabled, audience) */
function sixBlocks(): array
{
    return [
        ...freeBlocks(),
        'accueil' => ['accueil', ['title' => 'Notre mariage', 'subtitle' => '']],
        'programme' => ['programme', ['title' => 'Programme', 'intro' => '', 'showVenues' => true, 'mapUrl' => '']],
        'infos' => ['infos', ['title' => 'Infos', 'items' => [['label' => 'Parking', 'text' => 'Sur place.']]]],
        'histoire' => ['histoire', ['title' => 'Notre histoire', 'body' => "Un.\n\nDeux."]],
        'texte-image' => ['texte-image', ['title' => 'À propos', 'body' => '', 'imageSide' => 'left', 'mediaId' => '0194f0aa-0000-7000-8000-0000000000aa']],
        'repondre' => ['repondre', ['title' => 'Répondre', 'intro' => '', 'buttonLabel' => 'Répondre']],
    ];
}

/** @return list<string> */
function errorsOfBlock(string $type, array $props, ?Closure $change = null): array
{
    $block = ['type' => $type, 'props' => ['id' => 'b1', 'enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []], 'reveal' => 'none', ...$props]];

    if ($change !== null) {
        $block = $change($block);
    }

    return validate(['fr' => ['root' => ['props' => new stdClass], 'content' => [aSection([$block])], 'zones' => []]]);
}

/**
 * Une section valide dont la première colonne contient `$column1` ; `$props` remplace des réglages, `$extra` ajoute des champs.
 *
 * @param  list<array<string, mixed>>  $column1
 * @param  array<string, mixed>  $props
 * @return array<string, mixed>
 */
function aSection(array $column1, array $props = [], string $type = 'section'): array
{
    return [
        'type' => $type,
        'props' => [
            'id' => $type.'-'.substr(md5(serialize($column1).serialize($props)), 0, 6), 'enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []],
            'reveal' => 'none', 'name' => '', 'layout' => '1', 'gap' => 'md', 'spaceBefore' => 'md', 'spaceAfter' => 'md',
            'background' => 'none', 'width' => 'centered', 'mobileOrder' => 'normal',
            'column1' => $column1, 'column2' => [], 'column3' => [], 'column4' => [],
            ...$props,
        ],
    ];
}

/** @return list<string> */
function errorsOfPage(array $content): array
{
    return validate(['fr' => ['root' => ['props' => new stdClass], 'content' => $content, 'zones' => []]]);
}

it('accepts each of the six blocks with valid content', function (string $type, array $props): void {
    expect(errorsOfBlock($type, $props))->toBe([]);
})->with(sixBlocks());

it('rejects a missing required field in each block', function (string $type, array $props): void {
    $required = array_key_first($props);

    expect(errorsOfBlock($type, $props, function (array $block) use ($required): array {
        unset($block['props'][$required]);

        return $block;
    }))->not->toBe([]);
})->with(sixBlocks());

it('rejects an extra field in each block', function (string $type, array $props): void {
    expect(errorsOfBlock($type, $props, function (array $block): array {
        $block['props']['onclick'] = 'alert(1)';

        return $block;
    }))->not->toBe([]);
})->with(sixBlocks());

it('rejects an image given as a free URL instead of a media identifier', function (): void {
    expect(errorsOfBlock('texte-image', ['title' => 'x', 'body' => '', 'imageSide' => 'left', 'mediaId' => 'https://tracker.example/pixel.png']))
        ->not->toBe([]);
});

it('rejects an unknown locale key and a __proto__ key, and requires fr (closed list of locales)', function (string $key): void {
    $puckData = '{"root":{"props":{}},"content":[],"zones":{}}';

    $errors = app(BlockValidator::class)->errors(json_decode('{"fr":'.$puckData.',"'.$key.'":'.$puckData.'}', false));

    expect($errors)->not->toBe([]);
})->with(['zz', '__proto__', 'FR', 'fr-CH', 'constructor']);

it('accepts the listed locales and refuses a document without fr', function (): void {
    $puckData = '{"root":{"props":{}},"content":[],"zones":{}}';
    $validator = app(BlockValidator::class);

    expect($validator->errors(json_decode('{"fr":'.$puckData.',"en":'.$puckData.',"de":'.$puckData.',"it":'.$puckData.'}', false)))->toBe([])
        ->and($validator->errors(json_decode('{"en":'.$puckData.'}', false)))->not->toBe([]);
});

it('does not echo the rejected value in its errors', function (): void {
    $errors = errorsOfBlock('programme', ['title' => 'x', 'intro' => '', 'showVenues' => true, 'mapUrl' => 'javascript:alert(SECRET)']);

    expect($errors)->not->toBe([])->and(implode(' ', $errors))->not->toContain('SECRET');
});

/** @return array<string, array{string, array<string, mixed>}> les blocs libres (hors histoire et texte+image, déjà dans les six) */
function freeBlocks(): array
{
    return [
        'titre' => ['titre', ['text' => 'Bienvenue', 'level' => 'h2', 'align' => 'center']],
        'texte' => ['texte', ['body' => "Un.\n\nDeux.", 'align' => 'left']],
        'image' => ['image', ['alt' => 'Les mariés', 'mediaId' => '0194f0aa-0000-7000-8000-0000000000aa']],
        'bouton' => ['bouton', ['label' => 'Voir le plan', 'url' => 'https://www.openstreetmap.org/', 'variant' => 'outline']],
        'espace' => ['espace', ['size' => 'lg']],
    ];
}

/*
 * Tâche 36, mise en page : sections -> colonnes -> sous-section -> colonnes -> blocs, 3 niveaux au plus, réglages en jetons.
 */

it('accepts a section with a sub-section in one of its columns', function (): void {
    $leaf = ['type' => 'titre', 'props' => ['id' => 't1', 'enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []], 'reveal' => 'zoom', 'text' => 'Titre', 'level' => 'h3', 'align' => 'left']];
    $sub = aSection([$leaf], ['layout' => '1-2', 'column2' => []], 'sous-section');
    $page = [aSection([$sub], ['layout' => '1-1', 'column2' => [['type' => 'titre', 'props' => [...$leaf['props'], 'id' => 't2']]]])];

    expect(errorsOfPage($page))->toBe([]);
});

it('refuses more than three levels: a sub-section inside a sub-section, and a section inside a column', function (): void {
    $leaf = ['type' => 'espace', 'props' => ['id' => 'e1', 'enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []], 'reveal' => 'none', 'size' => 'sm']];
    $inner = aSection([$leaf], [], 'sous-section');
    $tooDeep = aSection([$inner], [], 'sous-section');

    expect(errorsOfPage([aSection([$tooDeep])]))->not->toBe([])
        ->and(errorsOfPage([aSection([aSection([$leaf])])]))->not->toBe([])
        // Un bloc feuille ne peut pas être posé à la racine : la page est une pile de sections.
        ->and(errorsOfPage([$leaf]))->not->toBe([])
        // Une sous-section non plus.
        ->and(errorsOfPage([$inner]))->not->toBe([]);
});

it('refuses a layout outside the closed list, and any free value for a setting', function (string $key, string $value): void {
    expect(errorsOfPage([aSection([], [$key => $value])]))->not->toBe([]);
})->with([
    'layout' => ['layout', '1-3'],
    'five columns' => ['layout', '1-1-1-1-1'],
    'gap in pixels' => ['gap', '13px'],
    'space before in pixels' => ['spaceBefore', '40px'],
    'space after' => ['spaceAfter', '2rem'],
    'background colour' => ['background', '#ff0000'],
    'width' => ['width', '1200px'],
    'mobile order' => ['mobileOrder', 'random'],
]);

it('refuses content in a column the layout does not use, and accepts it in a used one', function (): void {
    $leaf = ['type' => 'espace', 'props' => ['id' => 'e1', 'enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []], 'reveal' => 'none', 'size' => 'sm']];

    expect(errorsOfPage([aSection([], ['layout' => '1-1', 'column2' => [$leaf]])]))->toBe([])
        ->and(errorsOfPage([aSection([], ['layout' => '1', 'column2' => [$leaf]])]))->not->toBe([])
        ->and(errorsOfPage([aSection([], ['layout' => '1-1-1', 'column4' => [$leaf]])]))->not->toBe([]);
});

it('refuses an unknown reveal effect and a background image given as a free URL', function (): void {
    expect(errorsOfPage([aSection([], ['reveal' => 'spin'])]))->not->toBe([])
        ->and(errorsOfPage([aSection([], ['background' => 'image', 'backgroundMedia' => 'https://tracker.example/x.png'])]))->not->toBe([])
        ->and(errorsOfPage([aSection([], ['background' => 'image', 'backgroundMedia' => '0194f0aa-0000-7000-8000-0000000000aa'])]))->toBe([]);
});

it('refuses an unsafe URL in a free button, deep in the tree', function (string $url): void {
    $button = ['type' => 'bouton', 'props' => ['id' => 'b1', 'enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []], 'reveal' => 'none', 'label' => 'Aller', 'url' => $url, 'variant' => 'solid']];

    expect(errorsOfPage([aSection([aSection([$button], [], 'sous-section')])]))->not->toBe([]);
})->with(['javascript:alert(1)', 'data:text/html,x', 'http://example.org']);
