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

/**
 * Texte en dur dans le JSX ou un attribut : heuristique proche de `react/jsx-no-literals` (texte entre balises)
 * plus le contrôle des attributs. Sert à vérifier qu'un fichier de la dette contient encore une violation.
 */
function hasHardcodedUiText(string $code): bool
{
    $withoutArrows = str_replace('=>', '', $code);

    return hardcodedUiAttributes($code) !== []
        || preg_match('/>\s*[^<>{}\n]*\p{L}{2}[^<>{}]*</u', $withoutArrows) === 1;
}

it('freezes the legacy English list: it can only shrink', function (): void {
    $legacy = json_decode((string) file_get_contents(resource_path('js/i18n/legacy-english.json')), true, flags: JSON_THROW_ON_ERROR)['files'];
    $frozen = [
        'resources/js/components/delete-user.tsx',
        'resources/js/components/manage-passkeys.tsx',
        'resources/js/components/manage-two-factor.tsx',
        'resources/js/components/passkey-item.tsx',
        'resources/js/components/passkey-register.tsx',
        'resources/js/components/two-factor-recovery-codes.tsx',
        'resources/js/components/two-factor-setup-modal.tsx',
        'resources/js/layouts/settings/layout.tsx',
        'resources/js/pages/auth/confirm-password.tsx',
        'resources/js/pages/auth/forgot-password.tsx',
        'resources/js/pages/auth/login.tsx',
        'resources/js/pages/auth/register.tsx',
        'resources/js/pages/auth/reset-password.tsx',
        'resources/js/pages/auth/two-factor-challenge.tsx',
        'resources/js/pages/auth/verify-email.tsx',
        'resources/js/pages/settings/appearance.tsx',
        'resources/js/pages/settings/profile.tsx',
        'resources/js/pages/settings/security.tsx',
        'resources/js/pages/welcome.tsx',
    ];

    // Retirer un fichier traduit : le retirer ici ET dans le JSON. L'ajouter est interdit.
    expect(array_values(array_diff($legacy, $frozen)))->toBe([], 'a file was ADDED to the legacy list')
        ->and($legacy)->toBe(array_values(array_intersect($frozen, $legacy)));
});

it('forces the removal of a legacy file once it no longer has a hardcoded text', function (): void {
    $legacy = json_decode((string) file_get_contents(resource_path('js/i18n/legacy-english.json')), true, flags: JSON_THROW_ON_ERROR)['files'];

    foreach ($legacy as $file) {
        expect(hasHardcodedUiText((string) file_get_contents(base_path($file))))
            ->toBeTrue("{$file} is translated: remove it from legacy-english.json and from the frozen list");
    }
});

it('detects hardcoded JSX text and ignores translated JSX', function (): void {
    expect(hasHardcodedUiText('<p>Bonjour tout le monde</p>'))->toBeTrue()
        ->and(hasHardcodedUiText("<p>\n    Hello\n</p>"))->toBeTrue()
        ->and(hasHardcodedUiText("<p>{t('a.b')}</p><Link className=\"x\">{t('c')}</Link>"))->toBeFalse()
        ->and(hasHardcodedUiText('const f = (a) => a; <div className="flex" />'))->toBeFalse();
});
