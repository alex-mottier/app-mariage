<?php

declare(strict_types=1);

/*
 * i18n FR (tâche 12) : aucune chaîne d'interface en dur dans les composants. Le texte entre balises est contrôlé par
 * la règle `react/jsx-no-literals` (vite.config.ts, `pnpm check`) ; ce test couvre ce que la règle ne voit pas : les
 * attributs qui portent du texte lu par l'utilisateur (title, placeholder, aria-label, alt, label, description).
 * Les fichiers du kit encore en anglais sont dans resources/js/i18n/legacy-english.json (dette, liste qui ne fait que
 * rétrécir).
 */

const UI_TEXT_ATTRIBUTES = 'title|placeholder|aria-label|alt|label|description|aria-description|helperText';

/**
 * @return list<string> les attributs de texte écrits en dur (littéral contenant au moins deux lettres)
 */
function hardcodedUiAttributes(string $code): array
{
    preg_match_all('/\b(?:'.UI_TEXT_ATTRIBUTES.')\s*=\s*"([^"{}]*\p{L}{2}[^"{}]*)"/u', $code, $matches);

    return $matches[0];
}

/**
 * @return list<string> chemins relatifs des .tsx contrôlés (hors kit shadcn, fichiers générés et dette listée)
 */
function i18nCheckedFiles(): array
{
    $legacy = json_decode((string) file_get_contents(resource_path('js/i18n/legacy-english.json')), true, flags: JSON_THROW_ON_ERROR)['files'];
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('js'), FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        $relative = 'resources/js/'.substr((string) $file->getPathname(), strlen(resource_path('js')) + 1);

        if (! str_ends_with($relative, '.tsx')
            || preg_match('#^resources/js/(components/ui|generated|routes|actions|wayfinder)/#', $relative)
            || in_array($relative, $legacy, true)) {
            continue;
        }

        $files[] = $relative;
    }

    sort($files);

    return $files;
}

it('detects a hardcoded text attribute', function (): void {
    expect(hardcodedUiAttributes('<input placeholder="Rechercher" className="p-2" /><X aria-label={t(\'a\')} />'))
        ->toBe(['placeholder="Rechercher"'])
        ->and(hardcodedUiAttributes('<img alt="Photo" /><Dialog title="Hi" />'))->toHaveCount(2)
        ->and(hardcodedUiAttributes('<div className="flex gap-2" data-test="side-panel" role="link" />'))->toBe([]);
});

it('has no hardcoded UI text attribute in translated components', function (): void {
    $files = i18nCheckedFiles();

    expect($files)->toContain('resources/js/shell/shell-layout.tsx', 'resources/js/guest/pages/home.tsx', 'resources/js/admin/pages/home.tsx');

    foreach ($files as $file) {
        expect(hardcodedUiAttributes((string) file_get_contents(base_path($file))))->toBe([], $file);
    }
});

it('only lists existing files in the legacy English list', function (): void {
    $legacy = json_decode((string) file_get_contents(resource_path('js/i18n/legacy-english.json')), true, flags: JSON_THROW_ON_ERROR)['files'];

    foreach ($legacy as $file) {
        expect(base_path($file))->toBeFile();
    }
});
