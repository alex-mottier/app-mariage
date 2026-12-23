<?php

declare(strict_types=1);

pest()->group('front');

/*
 * Tâche 12 : les entrées invité et admin n'importent ni shadcn complet, ni le code du back-office. Trois contrôles
 * indépendants : (1) le graphe d'imports des sources ; (2) le contenu du build (aucun marqueur de shadcn/Radix dans
 * les chunks atteignables) ; (3) le budget de poids (scripts/check-bundle-budget.mjs, `pnpm budget:check`).
 */

const SHELL_JS = 'resources/js';

/** Dossiers que seul le back-office a le droit d'atteindre. */
const BACK_OFFICE_ONLY = ['components', 'layouts', 'pages', 'hooks', 'shell', 'routes', 'actions', 'wayfinder', 'types'];

/** Paquets autorisés pour les entrées légères (tout le reste est refusé). */
const LIGHT_ENTRY_PACKAGES = ['react', 'react/jsx-runtime', '@inertiajs/react', 'clsx', 'tailwind-merge'];

/**
 * @return list<array{string, bool}> imports (spécificateur, `type` seulement) d'un fichier source
 */
function jsImports(string $path): array
{
    $code = (string) file_get_contents($path);
    $found = [];

    preg_match_all('/\bimport\s+(type\s+)?(?:[^\'";]*?\sfrom\s+)?[\'"]([^\'"]+)[\'"]/s', $code, $static, PREG_SET_ORDER);
    foreach ($static as $match) {
        $found[] = [$match[2], $match[1] !== ''];
    }

    preg_match_all('/\bimport\(\s*[\'"]([^\'"]+)[\'"]\s*\)/', $code, $dynamic);
    foreach ($dynamic[1] as $specifier) {
        $found[] = [$specifier, false];
    }

    preg_match_all('/\bexport\s+(?:type\s+)?(?:\*|\{[^}]*\})\s+from\s+[\'"]([^\'"]+)[\'"]/s', $code, $reexport);
    foreach ($reexport[1] as $specifier) {
        $found[] = [$specifier, false];
    }

    return $found;
}

function resolveLocalImport(string $specifier, string $from): ?string
{
    $base = str_starts_with($specifier, '@/')
        ? base_path(SHELL_JS.'/'.substr($specifier, 2))
        : dirname($from).'/'.$specifier;

    foreach (['', '.ts', '.tsx', '/index.ts', '/index.tsx'] as $suffix) {
        if (is_file($base.$suffix)) {
            return (string) realpath($base.$suffix);
        }
    }

    return null;
}

/**
 * @return array{files: list<string>, packages: list<string>, unresolved: list<string>} fermeture des imports (hors `import type`)
 */
function importClosure(string $entry): array
{
    $queue = [(string) realpath(base_path($entry))];
    $files = $packages = $unresolved = [];

    while ($queue !== []) {
        $file = array_pop($queue);

        if (in_array($file, $files, true)) {
            continue;
        }

        $files[] = $file;

        foreach (jsImports($file) as [$specifier, $typeOnly]) {
            if ($typeOnly) {
                continue;
            }

            if (str_starts_with($specifier, '@/') || str_starts_with($specifier, '.')) {
                $resolved = resolveLocalImport($specifier, $file);
                $resolved === null ? $unresolved[] = "{$specifier} (from {$file})" : $queue[] = $resolved;

                continue;
            }

            $packages[] = $specifier;
        }
    }

    return ['files' => $files, 'packages' => array_values(array_unique($packages)), 'unresolved' => $unresolved];
}

dataset('light entries', [
    'guest' => ['resources/js/guest.tsx', 'admin'],
    'admin' => ['resources/js/admin.tsx', 'guest'],
]);

it('keeps light entries free of shadcn, back-office code and heavy packages', function (string $entry, string $otherEntryDir): void {
    $closure = importClosure($entry);
    $root = (string) realpath(base_path(SHELL_JS));

    expect($closure['unresolved'])->toBe([]);

    foreach ($closure['files'] as $file) {
        $relative = substr($file, strlen($root) + 1);
        $top = explode('/', $relative)[0];

        expect(in_array($top, BACK_OFFICE_ONLY, true))->toBeFalse("{$entry} reaches back-office code: {$relative}")
            ->and($top === $otherEntryDir)->toBeFalse("{$entry} reaches the other light entry: {$relative}");
    }

    expect(array_values(array_diff($closure['packages'], LIGHT_ENTRY_PACKAGES)))
        ->toBe([], "{$entry} imports packages outside the allowlist");
})->with('light entries');

it('has no light entry file outside the import closure check (every guest and admin file is reachable)', function (): void {
    // Un fichier de guest/ ou admin/ qui échapperait à la fermeture (page non importée) est quand même chargé par
    // le glob des pages : on le contrôle aussi, directement.
    foreach (['guest', 'admin'] as $dir) {
        foreach (glob(base_path(SHELL_JS."/{$dir}/{,*/}*.ts{,x}"), GLOB_BRACE) ?: [] as $file) {
            foreach (jsImports($file) as [$specifier, $typeOnly]) {
                if ($typeOnly || str_starts_with($specifier, '.')) {
                    continue;
                }

                $local = str_starts_with($specifier, '@/');
                $top = $local ? explode('/', substr($specifier, 2))[0] : null;

                $local
                    ? expect(in_array($top, BACK_OFFICE_ONLY, true))->toBeFalse("{$file} imports {$specifier}")
                    : expect(in_array($specifier, LIGHT_ENTRY_PACKAGES, true))->toBeTrue("{$file} imports {$specifier}");
            }
        }
    }
});

it('ships no shadcn or Radix marker in the chunks reachable from the light entries', function (string $entry): void {
    $manifestPath = public_path('build/manifest.json');
    expect($manifestPath)->toBeFile('run pnpm build first');

    /** @var array<string, array{file: string, imports?: list<string>, dynamicImports?: list<string>}> $manifest */
    $manifest = json_decode((string) file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);
    $queue = [$entry];
    $seen = [];

    while ($queue !== []) {
        $key = array_pop($queue);

        if (isset($seen[$key]) || ! isset($manifest[$key])) {
            continue;
        }

        $seen[$key] = $manifest[$key]['file'];
        array_push($queue, ...($manifest[$key]['imports'] ?? []), ...($manifest[$key]['dynamicImports'] ?? []));
    }

    expect($seen)->not->toBeEmpty();

    foreach ($seen as $file) {
        $content = (string) file_get_contents(public_path('build/'.$file));

        expect($content)->not->toMatch('/data-slot=|radix-|lucide|sonner|passkey/i', "{$entry} chunk {$file}");
    }
})->with(['resources/js/guest.tsx', 'resources/js/admin.tsx']);

it('budgets every Vite JS entry, none optional, and measures their pages', function (): void {
    $config = json_decode((string) file_get_contents(base_path('bundle-budget.json')), true, flags: JSON_THROW_ON_ERROR);
    preg_match_all("#'(resources/js/[a-z-]+\.tsx)'#", (string) file_get_contents(base_path('vite.config.ts')), $inputs);

    expect($inputs[1])->toEqualCanonicalizing(['resources/js/app.tsx', 'resources/js/guest.tsx', 'resources/js/admin.tsx']);

    foreach ($inputs[1] as $entry) {
        $budget = $config['entries'][$entry] ?? null;

        expect($budget)->not->toBeNull("no budget for {$entry}")
            ->and($budget['optional'] ?? false)->toBeFalse("{$entry} must not be optional")
            ->and($budget['requirePages'] ?? false)->toBeTrue("{$entry} must require measured pages")
            ->and($budget)->toHaveKeys(['maxJsGzipKb', 'maxCssGzipKb', 'maxTotalJsGzipKb', 'maxPageJsGzipKb', 'cssEntries']);
    }
});
