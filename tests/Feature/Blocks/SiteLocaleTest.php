<?php

declare(strict_types=1);

use App\Support\Blocks\BlockSchema;
use App\Support\Blocks\SiteLocale;

it('lists exactly the languages of the generated JSON Schema, fr being the only required one', function (): void {
    $document = BlockSchema::default()->document();

    expect(array_map(fn (SiteLocale $locale): string => $locale->value, SiteLocale::cases()))
        ->toBe(array_keys(get_object_vars($document->properties)))
        ->and($document->required)->toBe([SiteLocale::DEFAULT->value]);
});

it('falls back to the default language for an unknown application locale', function (): void {
    expect(SiteLocale::fromApp('de'))->toBe(SiteLocale::De)
        ->and(SiteLocale::fromApp('xx'))->toBe(SiteLocale::Fr);
});
