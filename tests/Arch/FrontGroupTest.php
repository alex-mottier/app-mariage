<?php

declare(strict_types=1);

/*
 * Tâche 6d : la CI lance `pest --group=front` (SQLite, sans Postgres ni S3) quand seul le front change. Tout test
 * de `tests/` qui lit le front (resources/js, resources/css, public/build, serveur SSR) ou vérifie un composant Inertia
 * (`->component(` ou `->assertComponent(`, qui lisent resources/js/pages), ou lance `blocks:check` (`generate-block-schemas`,
 * qui lit resources/js/blocks/definitions), ou cite un helper de `tests/Support` qui le fait, doit donc être dans ce groupe,
 * sinon une PR front passerait sans lui.
 * Le groupe se déclare en tête du fichier par `pest()->group('front');` (ou `#[Group('front')]` pour un test en classe).
 */
const FRONT_READS = '#resources/(?:js|css)|resource_path\(\s*[\'"](?:js|css)|public/build|public_path\(\s*[\'"]build|->component\s*\(|->assertComponent\s*\(|Vite::|generate-block-schemas|blocks:check#';

/** Vrai si le fichier porte le marqueur du groupe `front` (Pest fonctionnel ou attribut de classe). */
function inFrontGroup(string $source): bool
{
    return preg_match("#pest\(\)->group\('front'\);|\#\[Group\('front'\)\]#", $source) === 1;
}

/**
 * Les helpers de `tests/Support` qui lisent le front, repérés par le même motif (aujourd'hui `GuestSsrServer`) : un test
 * qui cite leur classe lit donc le front par leur intermédiaire. Rien à tenir à la main, un nouveau helper est vu seul.
 *
 * @return list<string> noms de classe (nom de fichier sans `.php`)
 */
function frontHelpers(): array
{
    $helpers = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__).'/Support', FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if ($file->getExtension() === 'php' && preg_match(FRONT_READS, (string) file_get_contents($file->getPathname())) === 1) {
            $helpers[] = $file->getBasename('.php');
        }
    }

    sort($helpers);

    return $helpers;
}

it('knows at least the SSR helper among the Support helpers that read the front', function (): void {
    expect(frontHelpers())->toContain('GuestSsrServer');
});

it('puts every test that reads the front in the front group', function (): void {
    $offenders = [];
    $helpers = frontHelpers();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__), FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        $path = str_replace('\\', '/', $file->getPathname());

        // tests/Browser a sa propre CI ; les helpers (Support) ne sont pas des tests (ils sont scannés à part) ; ce fichier cite les motifs.
        if (! str_ends_with($path, 'Test.php') || str_contains($path, '/Browser/') || str_contains($path, '/Support/') || $file->getFilename() === 'FrontGroupTest.php') {
            continue;
        }

        $source = (string) file_get_contents($path);

        $readsFront = preg_match(FRONT_READS, $source) === 1
            || ($helpers !== [] && preg_match('#\b(?:'.implode('|', $helpers).')\b#', $source) === 1);

        if ($readsFront && ! inFrontGroup($source)) {
            $offenders[] = substr($path, strpos($path, '/tests/') + 1);
        }
    }

    sort($offenders);

    expect($offenders)->toBe([], "These tests read the front: add `pest()->group('front');` after declare(strict_types=1);");
});
