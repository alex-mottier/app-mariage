<?php

declare(strict_types=1);

use App\Support\Blocks\BlockSchema;

it('derives the public props of every block from its definition, without editor-only fields or columns', function (): void {
    $schema = BlockSchema::default();
    $public = $schema->publicProps();

    expect(array_keys($public))->toBe(array_keys($schema->blocks()))
        ->and($public['titre'])->toBe(['id', 'reveal', 'text', 'level', 'align']);

    foreach ($public as $type => $props) {
        expect($props)->toContain('id')->not->toContain('enabled', 'audience', 'name', 'column1', 'column2', 'column3', 'column4');
    }

    expect($public['section'])->toContain('layout', 'gap')->and($public['sous-section'])->toContain('layout');
});
