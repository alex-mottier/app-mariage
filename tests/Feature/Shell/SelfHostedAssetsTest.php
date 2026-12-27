<?php

declare(strict_types=1);

pest()->group('front');

use App\Domains\Core\Internal\Wedding;

/*
 * Conformité (C) : aucune requête vers un domaine tiers depuis les trois entrées, polices comprises. Test sans
 * navigateur (décision d'Alex, tâche 7 : navigateur simulé accepté jusqu'aux tests de bout en bout) : il lit le HTML
 * rendu de chaque hôte et le CSS/JS buildé. Une vraie capture réseau (Playwright) reste à faire (idées parquées).
 * Prérequis : `pnpm build` (comme les autres tests Feature qui rendent une page).
 */

/**
 * @return array<string, string> nom => URL de la page d'accueil de chaque entrée
 */
function shellEntryUrls(): array
{
    return [
        'back-office' => 'https://'.config('hosts.app').'/',
        'admin' => 'https://'.config('hosts.admin').'/login',
        'guest' => 'https://demo.'.config('hosts.guest_domain').'/',
    ];
}

/**
 * @return list<string> les URL des attributs href/src et des url()/@import du HTML (blocs <style> compris)
 */
function referencedUrls(string $html): array
{
    preg_match_all('/\b(?:href|src|srcset|poster|action|data)\s*=\s*["\']([^"\']+)["\']/i', $html, $attributes);
    preg_match_all('/url\(\s*["\']?([^)"\']+)/i', $html, $urls);
    preg_match_all('/@import\s+(?:url\(\s*)?["\']?([^)"\';\s]+)/i', $html, $imports);

    return array_values(array_unique([...$attributes[1], ...$urls[1], ...$imports[1]]));
}

function isExternalUrl(string $url, string $ownHost): bool
{
    if (! preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//([^/:?\#]+)#i', $url, $match)) {
        return false;
    }

    return strtolower($match[1]) !== $ownHost;
}

it('renders no reference to a third-party host on any entry', function (string $entry): void {
    Wedding::factory()->published()->create(['slug' => 'demo']);
    $url = shellEntryUrls()[$entry];

    $html = $this->get($url)->assertOk()->getContent();
    $external = array_filter(referencedUrls((string) $html), fn (string $ref): bool => isExternalUrl($ref, (string) parse_url($url, PHP_URL_HOST)));

    expect($external)->toBe([], "{$entry} references: ".implode(', ', $external))
        ->and((string) $html)->not->toMatch('/fonts\.(bunny\.net|googleapis\.com|gstatic\.com)/i');
})->with(['back-office', 'admin', 'guest']);

it('ships the font files and no remote URL in the built CSS and JS', function (): void {
    $assets = public_path('build/assets');
    $css = glob($assets.'/*.css') ?: [];

    expect($css)->not->toBeEmpty('run pnpm build first');

    // Schibsted Grotesk (titres) et Public Sans (texte), sous-ensemble `latin` au minimum : auto-hébergés (C).
    foreach (['schibsted-grotesk-latin-wght-normal', 'public-sans-latin-wght-normal'] as $font) {
        expect(glob($assets.'/'.$font.'-*.woff2') ?: [])->not->toBeEmpty("{$font} must be bundled (self-hosted)");
    }

    foreach ($css as $file) {
        $content = (string) file_get_contents($file);

        foreach (referencedUrls($content) as $reference) {
            expect($reference)->not->toMatch('#^(?:https?:)?//#i', basename($file).' references '.$reference);

            if (str_ends_with($reference, '.woff2')) {
                expect(public_path(ltrim($reference, '/')))->toBeFile();
            }
        }
    }

    // Aucun fournisseur de polices ni domaine tiers dans le JS buildé (chaînes https:// autorisées seulement vers
    // des documentations du code des bibliothèques : on ne contrôle que les fournisseurs de polices et de CDN).
    foreach (glob($assets.'/*.js') ?: [] as $file) {
        expect((string) file_get_contents($file))
            ->not->toMatch('/fonts\.(bunny\.net|googleapis\.com|gstatic\.com)|cdn\.jsdelivr|unpkg\.com|cdnjs\./i', basename($file));
    }
});

it('declares the font families served by the bundled files', function (): void {
    $theme = (string) file_get_contents(resource_path('css/theme-backoffice.css'));

    expect($theme)->toContain("@import '@fontsource-variable/schibsted-grotesk/wght.css'")
        ->and($theme)->toContain("@import '@fontsource-variable/public-sans/wght.css'")
        ->and($theme)->toContain("'Schibsted Grotesk Variable'")
        ->and($theme)->toContain("'Public Sans Variable'")
        ->and((string) file_get_contents(resource_path('css/theme.css')))->not->toContain('fontsource')
        ->and((string) file_get_contents(resource_path('views/partials/head-base.blade.php')))->not->toContain('@fonts');
});
