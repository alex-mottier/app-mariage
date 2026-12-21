<?php

declare(strict_types=1);

pest()->group('front');

/*
 * Tâche 36 (relecture de la tâche 17, S4) : `happy-dom` est un DOM simulé pour les tests de l'éditeur. Il n'assainit rien
 * et ne doit jamais servir à nettoyer du texte riche, ni côté serveur ni dans le code livré. L'assainissement du texte
 * riche est côté serveur (tâche 37a, `RichTextSanitizer`) ; le front ne rend jamais de HTML injecté.
 */
const ROOT = __DIR__.'/../..';

it('keeps happy-dom a dev dependency used by tests only', function (): void {
    $package = json_decode((string) file_get_contents(ROOT.'/package.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($package['dependencies'] ?? [])->not->toHaveKey('happy-dom')
        ->and($package['devDependencies'])->toHaveKey('happy-dom');

    $offenders = [];

    foreach (['resources/js', 'app', 'scripts'] as $directory) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT.'/'.$directory, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $path = $file->getPathname();

            if (! in_array($file->getExtension(), ['ts', 'tsx', 'js', 'jsx', 'mjs', 'php'], true) || preg_match('/(\.test|test-support)\.[jt]sx?$/', $path) === 1) {
                continue;
            }

            if (str_contains((string) file_get_contents($path), 'happy-dom')) {
                $offenders[] = $path;
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('never injects raw markup anywhere in the shipped front code (S4)', function (): void {
    // Seule exception : le SVG du code QR de l'authentification à deux facteurs, produit par le serveur (jamais saisi par un utilisateur).
    $allowed = ['resources/js/components/two-factor-setup-modal.tsx'];
    $offenders = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT.'/resources/js', FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        $path = substr($file->getPathname(), strlen(ROOT) + 1);

        if (! in_array($file->getExtension(), ['ts', 'tsx', 'js', 'jsx', 'mjs'], true) || preg_match('/(\.test|test-support)\.[jt]sx?$/', $path) === 1 || in_array($path, $allowed, true)) {
            continue;
        }

        $source = (string) file_get_contents($file->getPathname());

        if (preg_match('/dangerouslySetInnerHTML|\.innerHTML\s*=|\.outerHTML\s*=|insertAdjacentHTML|document\.write\(|innerHTML\s*\+=|outerHTML\s*\+=|createContextualFragment|srcDoc/i', $source) === 1) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});

it('only allows the server-made two-factor QR code to set markup', function (): void {
    $source = (string) file_get_contents(ROOT.'/resources/js/components/two-factor-setup-modal.tsx');

    expect(substr_count($source, 'dangerouslySetInnerHTML'))->toBe(1)
        ->and($source)->toContain('qrCodeSvg');
});
