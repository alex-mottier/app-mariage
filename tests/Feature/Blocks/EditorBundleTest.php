<?php

declare(strict_types=1);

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

it('loads Puck only on demand in the back-office: the entry and its static imports do not contain it', function (): void {
    foreach (reachableJs('resources/js/app.tsx', dynamic: false) as $file) {
        expect((string) file_get_contents(public_path('build/'.$file)))
            ->not->toMatch('/dnd-kit|tiptap/i', "static back-office chunk {$file}");
    }

    $editor = collect(reachableJs('resources/js/app.tsx', dynamic: true))
        ->contains(fn (string $file): bool => str_contains((string) file_get_contents(public_path('build/'.$file)), 'dnd-kit'));

    expect($editor)->toBeTrue('the editor chunk is part of the build');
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
