<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/*
 * Tâche 17 : la route de démonstration de l'éditeur (back-office). Réservée à `local`/`testing`, authentifiée, et
 * l'enregistrement passe par le même JSON Schema que le site invité.
 */

function editorUrl(): string
{
    return 'https://'.config('hosts.app').'/demo/editor';
}

function demoJson(): string
{
    return (string) file_get_contents(resource_path('blocks/fixtures/demo-site.json'));
}

beforeEach(function (): void {
    config(['inertia.ssr.enabled' => false]);
});

it('requires a signed-in, verified user', function (): void {
    $this->get(editorUrl())->assertRedirect();
    $this->post(editorUrl(), ['document' => demoJson()])->assertRedirect();
});

it('serves the editor page with the document as JSON text', function (): void {
    $this->actingAs(User::factory()->create())->get(editorUrl())
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('blocks/spike-editor')
            ->where('editor.locale', 'fr')
            ->where('editor.saveUrl', route('spike.editor.store'))
            ->where('editor.documentJson', fn (string $json): bool => json_decode($json, true)['fr']['content'][0]['type'] === 'programme'));
});

it('stores a valid document in the session and serves it back', function (): void {
    $document = json_decode(demoJson(), false);
    $document->fr->content[0]->props->title = 'Notre programme';
    $user = User::factory()->create();

    $this->actingAs($user)->post(editorUrl(), ['document' => json_encode($document)])->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($user)->get(editorUrl())->assertInertia(
        fn ($page) => $page->where('editor.documentJson', fn (string $json): bool => json_decode($json, true)['fr']['content'][0]['props']['title'] === 'Notre programme'),
    );
});

it('refuses an invalid document and keeps the previous one', function (): void {
    $document = json_decode(demoJson(), false);
    $document->fr->content[0]->props->mapUrl = 'javascript:alert(1)';

    $this->actingAs(User::factory()->create())
        ->post(editorUrl(), ['document' => json_encode($document)])
        ->assertSessionHasErrors('document');

    $this->get(editorUrl())->assertInertia(
        fn ($page) => $page->where('editor.documentJson', fn (string $json): bool => json_decode($json, true)['fr']['content'][0]['props']['mapUrl'] !== 'javascript:alert(1)'),
    );
});

it('answers 404 outside local and testing', function (): void {
    config(['app.url' => 'https://'.config('hosts.app')]);
    app()->detectEnvironment(fn () => 'production');

    $this->actingAs(User::factory()->create())->get(editorUrl())->assertNotFound();
    // Hors `testing`, le jeton CSRF est exigé : on l'écarte pour n'éprouver que la garde d'environnement.
    $this->withoutMiddleware(PreventRequestForgery::class)->post(editorUrl(), ['document' => demoJson()])->assertNotFound();
});
