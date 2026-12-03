<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Support\Facades\Route;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\NoteTable;

/*
 * Site invité : le sous-domaine `{slug}` fixe le mariage courant (tâche 14). Slug inconnu : 404, sans jamais
 * atteindre l'action.
 */

function guestHost(string $slug): string
{
    return "https://{$slug}.".config('hosts.guest_domain');
}

it('answers 404 for a slug that is valid but has no wedding', function (): void {
    $this->get(guestHost('inconnu').'/')->assertNotFound();
});

it('sets the wedding of the sub-domain as the current context', function (): void {
    NoteTable::create();
    $a = Wedding::factory()->create(['slug' => 'alpha']);
    $b = Wedding::factory()->create(['slug' => 'bravo']);
    app(WeddingContext::class)->run($a, fn () => Note::create(['body' => 'secret A']));
    app(WeddingContext::class)->run($b, fn () => Note::create(['body' => 'secret B']));

    Route::middleware(['web', 'wedding.guest'])
        ->domain('{slug}.'.config('hosts.guest_domain'))
        ->where(['slug' => config('hosts.slug_pattern')])
        ->group(function (): void {
            Route::get('/_test/notes', fn () => response()->json([
                'wedding' => app(WeddingContext::class)->wedding()->slug,
                'notes' => Note::query()->pluck('body'),
            ]))->name('test.guest.notes');
        });

    $this->getJson(guestHost('alpha').'/_test/notes')->assertOk()
        ->assertExactJson(['wedding' => 'alpha', 'notes' => ['secret A']]);
    $this->getJson(guestHost('bravo').'/_test/notes')->assertOk()
        ->assertExactJson(['wedding' => 'bravo', 'notes' => ['secret B']]);
});

it('gives every route of the guest group a context, whatever the route file declares', function (): void {
    $guestRoutes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => str_contains((string) $route->getDomain(), '{slug}'));

    expect($guestRoutes)->not->toBeEmpty();

    foreach ($guestRoutes as $route) {
        expect($route->gatherMiddleware())->toContain('wedding.guest');
    }
});
