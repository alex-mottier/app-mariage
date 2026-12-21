<?php

declare(strict_types=1);

/*
 * Tâche 6d : la CI lance `pest --group=front` (SQLite, sans Postgres ni S3) quand seul le front change. Tout test
 * de `tests/` qui lit le front (resources/js, resources/css, public/build, serveur SSR) ou vérifie un composant Inertia
 * (`->component(`, qui lit resources/js/pages) doit donc être dans ce groupe, sinon une PR front passerait sans lui.
 * Le groupe se déclare en tête du fichier par `pest()->group('front');` (ou `#[Group('front')]` pour un test en classe).
 */
const FRONT_READS = '#resources/(?:js|css)|resource_path\(\s*[\'"](?:js|css)|public/build|GuestSsrServer|->component\(#';

it('puts every test that reads the front in the front group', function (): void {
    $offenders = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__), FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        $path = str_replace('\\', '/', $file->getPathname());

        // tests/Browser a sa propre CI ; les helpers (Support) ne sont pas des tests ; ce fichier cite les motifs.
        if (! str_ends_with($path, 'Test.php') || str_contains($path, '/Browser/') || str_contains($path, '/Support/') || $file->getFilename() === 'FrontGroupTest.php') {
            continue;
        }

        $source = (string) file_get_contents($path);

        if (preg_match(FRONT_READS, $source) === 1 && ! preg_match("#pest\(\)->group\('front'\);|\#\[Group\('front'\)\]#", $source)) {
            $offenders[] = substr($path, strpos($path, '/tests/') + 1);
        }
    }

    sort($offenders);

    expect($offenders)->toBe([], "These tests read the front: add `pest()->group('front');` after declare(strict_types=1);");
});
