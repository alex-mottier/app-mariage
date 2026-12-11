<?php

declare(strict_types=1);

/**
 * S8 : les props Inertia du site du mariage sont des DTO laravel-data, jamais un tableau brut (types générés, pas écrits à la main).
 */
it('passes only DTOs, scalars or queries as props of the guest pages', function (string $file): void {
    $source = (string) file_get_contents($file);

    preg_match_all('/Inertia::render\([^,]+,\s*\[(.*?)\n        \]\);/s', $source, $renders);

    foreach ($renders[1] as $props) {
        expect($props)->not->toMatch('/=>\s*(\[|[^\n,]*\?\s*[^\n,]*:\s*\[)/', 'a guest page prop is a raw array in '.basename($file));
    }
})->with(fn (): array => array_map(
    fn (string $file): array => [$file],
    array_filter(
        glob(dirname(__DIR__, 2).'/app/Http/Controllers/Guest*Controller.php') ?: [],
        fn (string $file): bool => str_contains((string) file_get_contents($file), 'Inertia::render('),
    ),
));
