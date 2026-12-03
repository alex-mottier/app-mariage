<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\NoteTable;

/*
 * Back-office : `/w/{wedding}` (slug) fixe le mariage courant (tâche 14), et test A/B d'isolation (S5).
 *
 * Les memberships (utilisateur ↔ mariage) sont la tâche 20. Ici l'ability `access-wedding` est refusée par défaut
 * dans l'application ; ce test la redéfinit avec une table de correspondance locale, la plus petite autorisation
 * qui permette de dire « l'utilisateur d'un mariage ». Les routes de test reprennent les middlewares du groupe réel
 * `w/{wedding}` de routes/web.php (leur présence est vérifiée plus bas).
 */

function weddingUrl(string $path): string
{
    return 'https://'.config('hosts.app').'/w/'.ltrim($path, '/');
}

beforeEach(function (): void {
    NoteTable::create();

    $this->a = Wedding::factory()->create(['slug' => 'alpha']);
    $this->b = Wedding::factory()->create(['slug' => 'bravo']);
    $context = app(WeddingContext::class);
    $this->noteA = $context->run($this->a, fn () => Note::create(['body' => 'secret A']));
    $this->noteB = $context->run($this->b, fn () => Note::create(['body' => 'secret B']));

    $this->userA = User::factory()->create();
    $this->userB = User::factory()->create();

    Route::middleware(['web', 'auth', 'verified', 'wedding.context'])
        ->domain(config('hosts.app'))
        ->prefix('w/{wedding}')
        ->group(function (): void {
            Route::get('_test/which', fn (Wedding $wedding) => response()->json([
                'bound' => $wedding->slug,
                'context' => app(WeddingContext::class)->wedding()->slug,
            ]));
            Route::get('_test/notes/{note}', fn (Wedding $wedding, Note $note) => response()->json(['body' => $note->body]));
        });
});

/** Mini-membership de test : id d'utilisateur => slugs accessibles. */
function grantAccess(array $memberships): void
{
    Gate::define('access-wedding', fn (User $user, Wedding $wedding): bool => in_array($wedding->slug, $memberships[$user->id] ?? [], true));
}

it('denies access to every wedding by default, with a 404', function (): void {
    $this->actingAs($this->userA)->getJson(weddingUrl('alpha/_test/which'))->assertNotFound();
});

it('redirects a visitor to the login page before resolving anything', function (): void {
    $this->get(weddingUrl('alpha/_test/which'))->assertRedirect();
});

it('binds the wedding of the URL to the context, by slug', function (): void {
    grantAccess([$this->userA->id => ['alpha']]);

    $this->actingAs($this->userA)->getJson(weddingUrl('alpha/_test/which'))
        ->assertOk()
        ->assertExactJson(['bound' => 'alpha', 'context' => 'alpha']);
});

it('does not resolve a wedding by its id', function (): void {
    grantAccess([$this->userA->id => ['alpha']]);

    $this->actingAs($this->userA)->getJson(weddingUrl($this->a->id.'/_test/which'))->assertNotFound();
});

it('answers the same 404 for an unknown wedding and for a wedding of someone else', function (): void {
    grantAccess([$this->userA->id => ['alpha']]);

    $unknown = $this->actingAs($this->userA)->getJson(weddingUrl('inconnu/_test/which'));
    $foreign = $this->actingAs($this->userA)->getJson(weddingUrl('bravo/_test/which'));

    $unknown->assertNotFound();
    $foreign->assertNotFound();
    expect($foreign->json('message'))->toBe($unknown->json('message'));
});

describe('A/B isolation (S5)', function (): void {
    beforeEach(function (): void {
        grantAccess([$this->userA->id => ['alpha'], $this->userB->id => ['bravo']]);
    });

    it('lets a member read the resources of their own wedding', function (): void {
        $this->actingAs($this->userA)->getJson(weddingUrl("alpha/_test/notes/{$this->noteA->id}"))
            ->assertOk()->assertExactJson(['body' => 'secret A']);
        $this->actingAs($this->userB)->getJson(weddingUrl("bravo/_test/notes/{$this->noteB->id}"))
            ->assertOk()->assertExactJson(['body' => 'secret B']);
    });

    it('answers 404 to a member of A on the wedding B, with its own resource id', function (): void {
        $this->actingAs($this->userA)->getJson(weddingUrl("bravo/_test/notes/{$this->noteB->id}"))
            ->assertNotFound()->assertDontSee('secret B');
    });

    it('answers 404 to a member of A who asks, through their own wedding, for a resource of B', function (): void {
        // Le mariage est le bon (A), l'identifiant est celui de B : seul le scope global l'arrête.
        $this->actingAs($this->userA)->getJson(weddingUrl("alpha/_test/notes/{$this->noteB->id}"))
            ->assertNotFound()->assertDontSee('secret B');
        $this->actingAs($this->userB)->getJson(weddingUrl("bravo/_test/notes/{$this->noteA->id}"))
            ->assertNotFound()->assertDontSee('secret A');
    });
});

it('fails closed on a {wedding} route that forgot the context middleware', function (): void {
    Route::middleware('web')->domain(config('hosts.app'))->get('w2/{wedding}', fn (Wedding $wedding) => $wedding->slug);

    $this->withoutExceptionHandling();

    expect(fn () => $this->get('https://'.config('hosts.app').'/w2/alpha'))->toThrow(MissingWeddingContext::class);
});

it('puts the context middleware on every route that carries a {wedding} parameter', function (): void {
    // Garde pour les routes à venir : le groupe réel (routes/web.php) est vide pour l'instant, les routes de test
    // ci-dessus en font partie et sont contrôlées avec les autres.
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => str_contains($route->uri(), '{wedding}'));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        expect($route->gatherMiddleware())->toContain('auth', 'wedding.context');
    }
});
