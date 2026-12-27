<?php

declare(strict_types=1);

pest()->group('front');

use App\Models\User;

/*
 * Tâche 12b (design.md) : le design system Faire-part ne vaut que pour le back-office et l'admin. Le site du mariage
 * garde une base neutre, claire, sans police téléchargée ni classe `dark`. Contrôles sur le CSS et le JS buildés
 * (prérequis : `pnpm build`) ; le rendu visuel est validé par Alex sur la page de référence.
 */

/**
 * @return array<string, array{file: string, imports?: list<string>, dynamicImports?: list<string>}>
 */
function designViteManifest(): array
{
    $path = public_path('build/manifest.json');
    expect($path)->toBeFile('run pnpm build first');

    return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
}

function designBuiltCss(string $entry): string
{
    $manifest = designViteManifest();
    expect($manifest)->toHaveKey($entry);

    return (string) file_get_contents(public_path('build/'.$manifest[$entry]['file']));
}

/**
 * @return string le JS de tous les chunks atteignables depuis une entrée (statiques et dynamiques)
 */
function designBuiltJsFrom(string $entry): string
{
    $manifest = designViteManifest();
    $queue = [$entry];
    $seen = [];
    $code = '';

    while ($queue !== []) {
        $key = array_pop($queue);

        if (isset($seen[$key]) || ! isset($manifest[$key])) {
            continue;
        }

        $seen[$key] = true;
        $code .= (string) file_get_contents(public_path('build/'.$manifest[$key]['file']));
        array_push($queue, ...($manifest[$key]['imports'] ?? []), ...($manifest[$key]['dynamicImports'] ?? []));
    }

    return $code;
}

it('ships no font and no back-office font name in the guest CSS', function (): void {
    $css = designBuiltCss('resources/css/guest.css');

    expect($css)->not->toContain('@font-face')
        ->and($css)->not->toMatch('/fontsource|schibsted|public\s?sans|\.woff2?/i');
});

it('ships both self-hosted fonts in the back-office and admin CSS', function (string $entry): void {
    $css = designBuiltCss($entry);

    expect($css)->toContain('@font-face')
        ->and($css)->toContain('Schibsted Grotesk Variable')
        ->and($css)->toContain('Public Sans Variable')
        ->and($css)->not->toMatch('#url\(\s*["\']?(?:https?:)?//#i');
})->with(['resources/css/app.css', 'resources/css/admin.css']);

it('has no dark theme and no dark class on the guest entry', function (): void {
    expect((string) file_get_contents(resource_path('css/theme-guest.css')))->not->toMatch('/\.dark\b/')
        ->and(designBuiltCss('resources/css/guest.css'))->not->toMatch('/\.dark\b/')
        ->and((string) file_get_contents(resource_path('views/guest.blade.php')))->not->toMatch('/dark/i')
        ->and((string) file_get_contents(resource_path('views/partials/head-base.blade.php')))
        ->toContain('@if ($guest ?? false)');

    // Aucune variante `dark:` dans le code du site du mariage et de ses blocs.
    foreach (['guest', 'blocks/views'] as $dir) {
        foreach (glob(resource_path("js/{$dir}/{,*/}*.tsx"), GLOB_BRACE) ?: [] as $file) {
            expect((string) file_get_contents($file))->not->toMatch('/\bdark:/', $file);
        }
    }
});

it('keeps the font imports out of the shared and guest theme files', function (): void {
    foreach (['theme.css', 'theme-guest.css', 'guest.css'] as $file) {
        expect((string) file_get_contents(resource_path("css/{$file}")))->not->toContain('fontsource', $file);
    }

    expect((string) file_get_contents(resource_path('css/guest.css')))->toContain("@import './theme-guest.css'")
        ->and((string) file_get_contents(resource_path('css/app.css')))->toContain("@import './theme-backoffice.css'")
        ->and((string) file_get_contents(resource_path('css/admin.css')))->toContain("@import './theme-backoffice.css'");
});

it('shows the platform banner on the admin entry only', function (): void {
    $marker = 'platform-banner';

    expect(designBuiltJsFrom('resources/js/admin.tsx'))->toContain($marker)
        ->and(designBuiltJsFrom('resources/js/app.tsx'))->not->toContain($marker)
        ->and(designBuiltJsFrom('resources/js/guest.tsx'))->not->toContain($marker);
});

it('serves the visual reference page in the local environment only, before authentication', function (): void {
    config(['inertia.ssr.enabled' => false, 'app.url' => 'https://'.config('hosts.app')]);
    $url = 'https://'.config('hosts.app').'/design';
    $user = User::factory()->create();

    // Hors `local` : 404 pour tous, sans passer par la redirection de connexion.
    foreach (['testing', 'production', 'staging'] as $environment) {
        $this->app->detectEnvironment(fn (): string => $environment);

        $this->get($url)->assertNotFound();
        $this->actingAs($user)->get($url)->assertNotFound();
    }

    $this->app->detectEnvironment(fn (): string => 'local');

    auth()->logout();
    $this->get($url)->assertRedirect();
    $this->actingAs($user)->get($url)->assertOk()
        ->assertInertia(fn ($page) => $page->component('design/reference'));
});
