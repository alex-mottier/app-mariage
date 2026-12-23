<?php

declare(strict_types=1);

pest()->group('front');

use App\Domains\Compliance\Public\Actions\PublishConsentText;
use App\Domains\Core\Internal\Wedding;
use Inertia\Inertia;

/*
 * Tâche 44b (C3) : page de confidentialité publique du site du mariage, avec les textes de consentement en vigueur.
 */

function privacyHost(string $slug): string
{
    return "https://{$slug}.".config('hosts.guest_domain');
}

/**
 * @return array<string, mixed>
 */
function privacyProps(string $slug): array
{
    test()->get(privacyHost($slug).'/confidentialite')->assertOk();

    return test()
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])
        ->get(privacyHost($slug).'/confidentialite')
        ->assertOk()
        ->json();
}

it('serves the privacy page of a published wedding with the current consent texts', function (): void {
    Wedding::factory()->published()->create(['slug' => 'lea-marc', 'partner_one' => 'Léa', 'partner_two' => 'Marc']);
    app(PublishConsentText::class)('health_allergies', 'Ancien texte');
    app(PublishConsentText::class)('health_allergies', 'Texte allergies');
    app(PublishConsentText::class)('health_on_behalf', 'Texte avec leur accord');

    $page = privacyProps('lea-marc');

    expect($page['component'])->toBe('privacy')
        ->and($page['props']['wedding'])->toBe(['partnerOne' => 'Léa', 'partnerTwo' => 'Marc'])
        ->and($page['props']['privacy']['home'])->toBe('/')
        ->and(array_column($page['props']['privacy']['consents'], 'purpose'))->toBe(['health_allergies', 'health_on_behalf'])
        ->and($page['props']['privacy']['consents'][0])->toMatchArray(['version' => 2, 'body' => 'Texte allergies'])
        ->and($page['props']['privacy']['consents'][1])->toMatchArray(['version' => 1, 'body' => 'Texte avec leur accord']);
});

it('renders without any consent text published', function (): void {
    Wedding::factory()->published()->create(['slug' => 'lea-marc']);

    expect(privacyProps('lea-marc')['props']['privacy']['consents'])->toBe([]);
});

it('is the same for every wedding, and never shows another wedding (A/B)', function (): void {
    Wedding::factory()->published()->create(['slug' => 'alpha', 'partner_one' => 'Ana', 'partner_two' => 'Ben']);
    Wedding::factory()->published()->create(['slug' => 'bravo', 'partner_one' => 'Zoé', 'partner_two' => 'Yan']);
    app(PublishConsentText::class)('health_allergies', 'Texte commun');

    $a = privacyProps('alpha');
    $b = privacyProps('bravo');

    expect($a['props']['wedding']['partnerOne'])->toBe('Ana')
        ->and($b['props']['wedding']['partnerOne'])->toBe('Zoé')
        ->and($a['props']['privacy'])->toBe($b['props']['privacy'])
        ->and(json_encode($b))->not->toContain('Ana');
});

it('answers a wedding that is not published exactly like an unknown slug', function (): void {
    Wedding::factory()->create(['slug' => 'secret', 'partner_one' => 'Ana']);

    $unpublished = $this->get(privacyHost('secret').'/confidentialite');
    $unknown = $this->get(privacyHost('inconnu').'/confidentialite');

    expect($unpublished->getStatusCode())->toBe(404)
        ->and($unpublished->getContent())->toBe($unknown->getContent())
        ->and($unpublished->getContent())->not->toContain('Ana');
});

it('is not served on the back-office host', function (): void {
    $this->get('https://'.config('hosts.app').'/confidentialite')->assertNotFound();
});

it('has a fixed path that the footer link of the site knows', function (): void {
    expect(route('guest.privacy', ['slug' => 'lea-marc'], false))->toBe('/confidentialite')
        ->and(file_get_contents(resource_path('js/guest/layouts/guest-layout.tsx')))->toContain("PRIVACY_PATH = '/confidentialite'");
});

it('does not read the household of the session', function (): void {
    $source = file_get_contents(app_path('Http/Controllers/GuestPrivacyController.php'));

    expect($source)->not->toContain('HouseholdGuard')->not->toContain('session(');
});
