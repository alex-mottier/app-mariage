<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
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
    Group::factory()->create(['name' => 'Amis']);
    Group::factory()->create(['name' => 'Famille']);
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

it('keeps the whole selection bar visible and clickable with a sheet open', function (int $width): void {
    Person::factory()->count(30)->create();

    $page = visit('/w/alpha/guests')->on()->desktop()->resize($width, 800);

    $page->assertSee('Marie Martin')->click('table tbody tr:first-child td:nth-child(4)')->assertSee('Prénom')->wait(0.6);
    $page->script("() => document.querySelector('table thead [role=checkbox]').click()");
    $page->wait(0.3);

    $box = $page->script(<<<'JS'
() => {
    const bar = document.querySelector('[data-test=selection-bar]');
    const button = [...bar.querySelectorAll('button')].find((b) => b.textContent.includes('Ajouter au groupe'));
    const r = button.getBoundingClientRect();
    const b = bar.getBoundingClientRect();
    const hit = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
    return { w: r.width, inBar: r.right <= b.right + 0.5 && r.left >= b.left, clickable: button.contains(hit), noOverflow: bar.scrollWidth <= bar.clientWidth };
}
JS);

    expect($box)->toBe(['w' => $box['w'], 'inBar' => true, 'clickable' => true, 'noOverflow' => true]);
})->with([1024, 1100, 1180, 1280, 1440]);

it('picks the groups of a new guest in the form and finds them on the saved sheet, at 375 px and 1280 px', function (int $width, int $height): void {
    $page = visit('/w/alpha/guests')->on()->desktop()->resize($width, $height);

    $page->click('[aria-label="Ajouter un invité"]')->assertSee('Nouvel invité')->wait(0.8);
    $page->assertSee('Appliqués avec la personne')->type('#person-first', 'Léa')->type('#person-last', 'Roux');
    $page->click('li:first-child > label[for^="person-group-"]')->screenshot(false, '24f-ajout-invite-'.$width);
    $page->click('[form="person-form"]')->assertSee('Léa Roux')->wait(0.8);

    expect($page->script("() => new URL(location.href).searchParams.get('panel')"))->toStartWith('person:')
        ->and($page->script("() => document.querySelectorAll('[aria-label^=\"Retirer Léa Roux du groupe\"]').length"))->toBe(1)
        ->and($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
    $page->assertNoJavaScriptErrors();
})->with([[375, 812], [1280, 800]]);

it('picks the groups of each person of a new household in the form', function (int $width, int $height): void {
    $page = visit('/w/alpha/guests?panel=household')->on()->desktop()->resize($width, $height);

    $page->assertSee('Contact du foyer')->wait(0.8);
    $page->type('#household-name', 'Famille Roux')->type('#member-0-first', 'Léa');
    $page->click('li:first-child > label[for^="member-0-group-"]')->screenshot(false, '24f-creation-foyer-'.$width);
    $page->click('[form="household-form"]')->assertSee('Famille Roux')->wait(0.8);

    expect($page->script("() => document.querySelectorAll('[aria-label^=\"Retirer Léa du groupe\"]').length"))->toBe(1);
    $page->assertNoJavaScriptErrors();
})->with([[375, 812], [1280, 800]]);
