<?php

declare(strict_types=1);

use App\Support\Blocks\RichTextLength;

/** Mêmes cas que le test front (`decode-entities.test.ts`) : une seule règle des deux côtés (m398). */
$cases = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/blocks/rich-text-length.json'), true, 512, JSON_THROW_ON_ERROR);

foreach ($cases as $case) {
    it('counts the visible length: '.$case['name'], function () use ($case): void {
        expect(RichTextLength::length($case['text']))->toBe($case['length']);
    });
}
