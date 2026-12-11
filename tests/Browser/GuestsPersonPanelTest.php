<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 24d : la fiche d'une personne et l'ajout d'un invité dans un vrai navigateur (Chromium sans tête), à 375 px et sur
 * ordinateur. Lancé par `composer test:browser` ; hors de `php artisan test`.
 */

beforeEach(function (): void {
    pest()->browser()->withHost(config('hosts.app'));

    $ab = TenantAB::fresh();
    $ab->actAsA();
    $user = Membership::factory()->create()->user;
    $martin = Household::factory()->create(['name' => 'Famille Martin']);
    $this->marie = Person::factory()->create(['first_name' => 'Marie', 'last_name' => 'Martin', 'household_id' => $martin->id]);
    $this->martin = $martin;
    $ab->actAsA();

    $this->actingAs($user);
});

it('opens the sheet of one person from a click on its row, on a desktop', function (): void {
    $page = visit('/w/alpha/guests')->on()->desktop()->resize(1280, 800);

    $page->assertSee('Marie Martin')->assertNoJavaScriptErrors();

    // Un clic sur la cellule Groupe (ni lien, ni case) ouvre la fiche de la personne, pas celle du foyer.
    $page->click('table tbody tr td:nth-child(4)')->assertSee('Voir le foyer')->assertSee('Prénom');

    expect($page->script("() => new URL(location.href).searchParams.get('panel')"))->toBe('person:'.$this->marie->id)
        ->and($page->script("() => document.querySelector('#person-first').value"))->toBe('Marie');
});

it('opens the household sheet from the household name, not the person sheet', function (): void {
    $page = visit('/w/alpha/guests')->on()->desktop()->resize(1280, 800);

    $page->click('table tbody tr td:nth-child(3) a')->assertSee('Contact du foyer');

    expect($page->script("() => new URL(location.href).searchParams.get('panel')"))->toBe('household:'.$this->martin->id);
});

it('adds a guest on its own at 375 px: a household of one is created and its sheet opens', function (): void {
    $page = visit('/w/alpha/guests')->on()->mobile()->resize(375, 812);

    $page->click('[aria-label="Ajouter un invité"]')->assertSee('Nouvel invité')->wait(0.6);
    $page->type('#person-first', 'Camille')->type('#person-last', 'Roux')->click('[form="person-form"]');
    $page->assertSee('Camille Roux')->assertNoJavaScriptErrors();

    expect($page->script("() => new URL(location.href).searchParams.get('panel')"))->toStartWith('person:')
        ->and($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
});
