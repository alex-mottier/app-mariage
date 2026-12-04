<?php

declare(strict_types=1);

/*
 * Tâche 36 (relecture de la tâche 17, S4) : `happy-dom` est un DOM simulé pour les tests de l'éditeur. Il n'assainit rien
 * et ne doit jamais servir à nettoyer du texte riche, ni côté serveur ni dans le code livré. L'assainissement du texte
 * riche est côté serveur (tâche 37) ; en attendant, le texte des blocs n'est jamais du HTML (`richText`).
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

            if (! in_array($file->getExtension(), ['ts', 'tsx', 'js', 'mjs', 'php'], true) || preg_match('/(\.test|test-support)\.tsx?$/', $path) === 1) {
                continue;
            }

            if (str_contains((string) file_get_contents($path), 'happy-dom')) {
                $offenders[] = $path;
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('never lets a block view inject markup (S4)', function (): void {
    foreach (glob(ROOT.'/resources/js/blocks/views/*.tsx') ?: [] as $file) {
        expect((string) file_get_contents($file))->not->toContain('dangerouslySetInnerHTML', $file);
    }
});
