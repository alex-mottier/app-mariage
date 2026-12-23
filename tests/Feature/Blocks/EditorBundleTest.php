<?php

declare(strict_types=1);

pest()->group('front');

/*
 * Tâche 17 (ADR 005, S18, conformité C) : ce que le build embarque. Puck (éditeur) et Zod (définitions) vivent dans le
 * back-office, chargés à la demande ; l'entrée invité n'en contient aucune trace ; aucun fichier compilé ne désigne un CDN
 * ou une police tiers. Lit public/build : `pnpm build` d'abord.
 */

/** @return array<string, array{file: string, imports?: list<string>, dynamicImports?: list<string>, css?: list<string>}> */
function viteManifest(): array
{
    $path = public_path('build/manifest.json');
    expect($path)->toBeFile('run pnpm build first');

    return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
}

/** @return list<string> fichiers JS atteignables depuis une entrée (imports statiques, et dynamiques si demandé) */
function reachableJs(string $entry, bool $dynamic): array
{
    $manifest = viteManifest();
    $queue = [$entry];
    $seen = [];

    while ($queue !== []) {
        $key = array_pop($queue);

        if (isset($seen[$key]) || ! isset($manifest[$key])) {
            continue;
        }

        $seen[$key] = $manifest[$key]['file'];
        array_push($queue, ...($manifest[$key]['imports'] ?? []), ...($dynamic ? ($manifest[$key]['dynamicImports'] ?? []) : []));
    }

    return array_values($seen);
}

it('keeps Puck and Zod out of every chunk the guest and admin entries can reach, dynamic imports included', function (string $entry): void {
    $files = reachableJs($entry, dynamic: true);
    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $code = (string) file_get_contents(public_path('build/'.$file));

        expect($code)->not->toMatch('/puckeditor|puck-|usePuck|dnd-kit|tiptap|ZodError|_zod\b|\$ZodType/i', "{$entry} reaches {$file}");
    }
})->with(['resources/js/guest.tsx', 'resources/js/admin.tsx']);

it('keeps Puck out of the static back-office chunks (it is loaded on demand, or not at all)', function (): void {
    // Tâche 36 : la page de démonstration de l'éditeur est retirée, donc plus aucune page ne charge l'éditeur Puck et il
    // n'est plus dans le build. La tâche 39 (édition) décidera s'il revient ; si oui, elle rétablit ici l'assertion
    // « le chunk de l'éditeur fait partie du build » et le budget `heavyChunks` de `bundle-budget.json`.
    foreach (reachableJs('resources/js/app.tsx', dynamic: false) as $file) {
        expect((string) file_get_contents(public_path('build/'.$file)))
            ->not->toMatch('/dnd-kit|tiptap/i', "static back-office chunk {$file}");
    }
});

it('ships no reference to a third-party CDN or font host in any compiled file', function (): void {
    $hosts = '/cdn\.puck\.run|rsms\.me|fonts\.googleapis|fonts\.gstatic|unpkg\.com|cdn\.jsdelivr|cloudinary/i';
    $checked = 0;

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(public_path('build'), FilesystemIterator::SKIP_DOTS)) as $file) {
        if (in_array($file->getExtension(), ['js', 'css'], true)) {
            expect((string) file_get_contents($file->getPathname()))->not->toMatch($hosts, $file->getFilename());
            $checked++;
        }
    }

    expect($checked)->toBeGreaterThan(10);
});
