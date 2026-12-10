<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 24c : la liste des invités dans un vrai navigateur (Chromium sans tête, pest-plugin-browser) à 375 px et sur
 * ordinateur : lignes empilées sans défilement horizontal, feuille du bas pour le panneau, landmarks nommés.
 * Lancé par `composer test:browser` et par le job `browser` de la CI ; hors de `php artisan test` (il exige Chromium).
 */

/** JS : une liste des problèmes de landmarks visibles (vide = bon). */
const LANDMARK_PROBLEMS = <<<'JS'
() => {
    const visible = (el) => el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden';
    const named = (el) => {
        const labelledBy = el.getAttribute('aria-labelledby');
        const byRef = labelledBy ? (document.getElementById(labelledBy)?.textContent ?? '').trim() : '';
        return (el.getAttribute('aria-label') ?? '').trim() !== '' || byRef !== '';
    };
    const problems = [];
    const mains = [...document.querySelectorAll('main, [role="main"]')].filter(visible);
    if (mains.length !== 1) problems.push('main count ' + mains.length);
    for (const el of document.querySelectorAll('nav, aside')) {
        if (visible(el) && !named(el)) problems.push('unnamed ' + el.tagName.toLowerCase());
    }
    if (document.querySelectorAll('main main, main [role="main"]').length > 0) problems.push('nested main');
    return problems;
}
JS;

beforeEach(function (): void {
    pest()->browser()->withHost(config('hosts.app'));

    $ab = TenantAB::fresh();
    $ab->actAsA();
    $user = Membership::factory()->create()->user;
    $martin = Household::factory()->create(['name' => 'Famille Martin']);
    Person::factory()->create(['first_name' => 'Marie', 'last_name' => 'Martin', 'household_id' => $martin->id]);
    Person::factory()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'household_id' => $martin->id]);
    Person::factory()->create(['first_name' => 'Anouk', 'last_name' => 'Zeller', 'household_id' => null]);
    $ab->actAsA();

    $this->actingAs($user);
});

it('stacks the guest list at 375 px without sideways scrolling', function (): void {
    $page = visit('/w/alpha/guests')->on()->mobile()->resize(375, 812);

    $page->assertSee('Marie Martin')
        ->assertSee('Famille Martin')
        ->assertNoJavaScriptErrors();

    // Une ligne empilée par personne, cibles d'au moins 44 px, le tableau n'est pas affiché.
    expect($page->script("() => document.querySelectorAll('[data-test=guest-list] > li').length"))->toBe(3)
        ->and($page->script("() => Math.min(...[...document.querySelectorAll('[data-test=guest-list] > li')].map((li) => li.getBoundingClientRect().height))"))->toBeGreaterThanOrEqual(44)
        ->and($page->script("() => document.querySelector('table')?.getClientRects().length ?? 0"))->toBe(0)
        ->and($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue()
        ->and($page->script('() => window.innerWidth'))->toBe(375);
});

it('gives every control of the filter bar the same 44 px height at 375 px', function (): void {
    $page = visit('/w/alpha/guests')->on()->mobile()->resize(375, 812);

    // Bascule de vue, filtres et « Sélectionner » : une seule hauteur, sinon la barre paraît bancale.
    $heights = $page->script("() => [...document.querySelectorAll('[role=group][aria-label] button, [role=group][aria-label] [role=combobox]')].filter((el) => el.closest('[role=group]').parentElement.closest('main') && el.getClientRects().length).map((el) => Math.round(el.getBoundingClientRect().height))");

    expect($heights)->not->toBeEmpty()
        ->and(array_unique($heights))->toBe([44]);
});

it('opens the panel as a bottom sheet at 375 px and closes it with Escape', function (): void {
    $page = visit('/w/alpha/guests?panel=foyer-test')->on()->mobile()->resize(375, 812);

    // Attend la fin du glissement d'ouverture (200 ms) avant de mesurer.
    $page->assertSee('Panneau introuvable')->wait(0.6);

    $box = $page->script("() => { const r = document.querySelector('[data-test=side-panel]').getBoundingClientRect(); return { left: r.left, right: r.right, top: r.top, bottom: r.bottom, vh: window.innerHeight }; }");

    // Collée en bas, pleine largeur, jamais plus de 85 % de la hauteur : on voit encore la page derrière.
    expect($box['left'])->toEqual(0)
        ->and($box['right'])->toEqual(375)
        ->and($box['bottom'])->toEqual($box['vh'])
        ->and($box['top'])->toBeGreaterThanOrEqual($box['vh'] * 0.15 - 1)
        ->and($page->script("() => document.querySelector('[data-test=side-panel-scrim]').getClientRects().length > 0"))->toBeTrue()
        ->and($page->script("() => document.activeElement === document.querySelector('[data-test=side-panel] h2')"))->toBeTrue();

    $page->keys('[data-test=side-panel] h2', 'Escape')->assertDontSee('Panneau introuvable');
});

it('names every landmark on the guest page, on a phone and on a desktop', function (): void {
    $phone = visit('/w/alpha/guests?panel=foyer-test')->on()->mobile()->resize(375, 812);
    $phone->assertSee('Panneau introuvable');

    expect($phone->script(LANDMARK_PROBLEMS))->toBe([]);

    $desktop = visit('/w/alpha/guests?panel=foyer-test')->on()->desktop()->resize(1280, 800);
    $desktop->assertSee('Panneau introuvable');

    expect($desktop->script(LANDMARK_PROBLEMS))->toBe([])
        ->and($desktop->script("() => document.querySelectorAll('nav[aria-label], aside[aria-label], aside[aria-labelledby], main').length"))->toBeGreaterThanOrEqual(4);
});

it('keeps the table and the side column on a desktop', function (): void {
    $page = visit('/w/alpha/guests?panel=foyer-test')->on()->desktop()->resize(1280, 800);

    // Attend la fin du glissement d'ouverture (200 ms) avant de mesurer.
    $page->assertSee('Panneau introuvable')->wait(0.6);

    expect($page->script("() => document.querySelector('table').getClientRects().length > 0"))->toBeTrue()
        ->and($page->script("() => getComputedStyle(document.querySelector('[data-test=guest-list]')).display"))->toBe('none')
        ->and($page->script("() => document.querySelector('[data-test=side-panel]').getBoundingClientRect().right"))->toEqual(1280)
        ->and($page->script("() => document.querySelector('[data-test=side-panel]').getBoundingClientRect().width"))->toEqual(400)
        ->and($page->script("() => getComputedStyle(document.querySelector('[data-test=side-panel-scrim]')).display"))->toBe('none');
});

it('uses the events section of the household panel at 375 px: reachable, tappable, exception saved', function (): void {
    // Le contexte (mariage A) et l'utilisateur viennent du `beforeEach`.
    $household = Household::factory()->create(['name' => 'Famille Durand']);
    Person::factory()->create(['first_name' => 'Paul', 'last_name' => 'Durand', 'household_id' => $household->id]);
    Event::factory()->create(['name' => 'Dîner', 'starts_at' => '2027-06-12 19:00']);

    $page = visit('/w/alpha/guests?panel=household:'.$household->id)->on()->mobile()->resize(375, 812);
    $page->assertSee('Famille Durand')->assertSee('Événements')->wait(0.6);

    $button = '[aria-label="Inviter Paul à Dîner"]';

    // Feuille du bas : le bouton est dans la feuille, sans défilement horizontal, et assez grand pour le doigt (44 px).
    expect($page->script("() => document.querySelector('[data-test=side-panel]').contains(document.querySelector('{$button}'))"))->toBeTrue()
        ->and($page->script("() => document.querySelector('{$button}').getBoundingClientRect().height"))->toBeGreaterThanOrEqual(44)
        ->and($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    // Le clic pose l'exception ; l'état affiché vient de la page rechargée par le serveur après la redirection.
    $page->click($button)->assertSee('Invité en plus')->assertSee('Son groupe : pas invité')->assertSee('Annuler l’exception (retirer)')->assertNoJavaScriptErrors();
});

it('has no selection bar on a phone until selecting, then a single-line sticky bar', function (): void {
    Person::factory()->count(25)->create(['household_id' => null]);

    $page = visit('/w/alpha/guests')->on()->mobile()->resize(375, 812);
    $page->assertSee('Marie Martin');

    // Sans sélection : ni barre ni cases ; un bouton « Sélectionner » avec les filtres.
    expect($page->script("() => document.querySelector('[data-test=selection-bar]')?.getClientRects().length ?? 0"))->toBe(0)
        ->and($page->script("() => document.querySelectorAll('[data-test=guest-list] [role=checkbox]').length"))->toBe(0)
        ->and($page->script("() => [...document.querySelectorAll('button')].some((b) => b.textContent.trim() === 'Sélectionner')"))->toBeTrue();

    $page->script("() => [...document.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Sélectionner').click()");
    $page->wait(0.3);

    // Cases visibles sans survol : opaques et assez larges pour être vues.
    expect($page->script("() => { const c = document.querySelector('[data-test=guest-list] [role=checkbox]'); return getComputedStyle(c).opacity === '1' && c.getBoundingClientRect().width >= 16; }"))->toBeTrue();

    $page->script("() => document.querySelectorAll('[data-test=guest-list] [role=checkbox]')[1].click()");
    $page->script("() => document.querySelectorAll('[data-test=guest-list] [role=checkbox]')[2].click()");
    $page->assertSee('2 sélectionnés')->script('() => window.scrollTo(0, 400)');
    $page->wait(0.3);

    // Collée en haut de l'écran, au-dessus de la barre basse.
    $box = $page->script("() => { const r = document.querySelector('[data-test=selection-bar]').getBoundingClientRect(); const nav = document.querySelector('nav.fixed').getBoundingClientRect(); return { top: r.top, bottom: r.bottom, navTop: nav.top }; }");

    expect($box['top'])->toBeGreaterThanOrEqual(0)->toBeLessThan(2)
        ->and($box['bottom'])->toBeLessThan($box['navTop'])
        ->and($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    // « Annuler » quitte le mode : la barre et les cases disparaissent.
    $page->script("() => [...document.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Annuler').click()");
    $page->wait(0.3);
    expect($page->script("() => document.querySelector('[data-test=selection-bar]')?.getClientRects().length ?? 0"))->toBe(0)
        ->and($page->script("() => document.querySelectorAll('[data-test=guest-list] [role=checkbox]').length"))->toBe(0);
});

/** JS : géométrie de la barre de sélection, de ses trois éléments et des débordements. */
const SELECTION_BAR_GEOMETRY = <<<'JS'
() => {
    const bar = document.querySelector('[data-test=selection-bar]');
    const box = bar.getBoundingClientRect();
    const clear = [...bar.querySelectorAll('button')].find((b) => b.textContent.includes('Tout désélectionner')).getBoundingClientRect();
    const add = [...bar.querySelectorAll('button')].find((b) => b.textContent.includes('Ajouter au groupe')).getBoundingClientRect();
    const status = bar.querySelector('[role=status]').getBoundingClientRect();
    return {
        barHeight: box.height,
        barRight: box.right,
        clearWidth: clear.width,
        clearHeight: clear.height,
        addHeight: add.height,
        addWidth: add.width,
        addRight: add.right,
        sameRow: Math.abs(clear.top - add.top) < 12 && Math.abs(status.top - add.top) < 20,
        scrolls: document.documentElement.scrollWidth > window.innerWidth || bar.scrollWidth > bar.clientWidth,
        order: clear.left < status.left && status.left < add.left,
    };
}
JS;

foreach ([320, 375] as $width) {
    it("keeps the phone selection bar on one line without overflow at {$width} px", function () use ($width): void {
        Person::factory()->count(5)->create(['household_id' => null]);

        $page = visit('/w/alpha/guests')->on()->mobile()->resize($width, 812);
        $page->assertSee('Marie Martin');
        $page->script("() => [...document.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Sélectionner').click()");
        $page->wait(0.3);
        $page->script("() => document.querySelectorAll('[data-test=guest-list] [role=checkbox]')[0].click()");
        $page->script("() => document.querySelectorAll('[data-test=guest-list] [role=checkbox]')[1].click()");
        $page->assertSee('2 sélectionnés');

        $g = $page->script(SELECTION_BAR_GEOMETRY);

        // Une ligne (hauteur d'une cible de 44 px plus le rembourrage), ✕ de 44 px, ordre ✕, nombre, bouton, rien ne déborde.
        expect($g['barHeight'])->toBeLessThanOrEqual(64)
            ->and($g['sameRow'])->toBeTrue()
            ->and($g['order'])->toBeTrue()
            ->and($g['clearWidth'])->toBeGreaterThanOrEqual(44)
            ->and($g['clearHeight'])->toBeGreaterThanOrEqual(44)
            ->and($g['addHeight'])->toBeGreaterThanOrEqual(44)
            ->and($g['addRight'])->toBeLessThanOrEqual($g['barRight'])
            ->and($g['barRight'])->toBeLessThanOrEqual($width)
            ->and($g['scrolls'])->toBeFalse()
            ->and($page->script("() => !!document.querySelector('[role=status]') && [...document.querySelectorAll('[data-test=selection-bar] [role=status]')].length"))->toBe(1)
            ->and($page->script("() => [...document.querySelectorAll('[data-test=selection-bar] button')].some((b) => b.textContent.includes('Tout désélectionner'))"))->toBeTrue();

        // À 320 px la place manque : le bouton devient une icône (nom accessible gardé), sans passer à la ligne.
        if ($width === 320) {
            expect($g['addWidth'])->toBeLessThanOrEqual(48);
        } else {
            expect($g['addWidth'])->toBeGreaterThan(100);
        }

        $page->assertNoJavaScriptErrors();
    });
}

it('adds a person to an existing group, creates a new one and removes her, from the household panel at 375 px', function (): void {
    $household = Household::factory()->create(['name' => 'Famille Lambert']);
    $anna = Person::factory()->create(['first_name' => 'Anna', 'last_name' => 'Lambert', 'household_id' => $household->id]);
    Group::factory()->create(['name' => 'Amis']);

    $page = visit('/w/alpha/guests?panel=household:'.$household->id)->on()->mobile()->resize(375, 812);
    $page->assertSee('Famille Lambert')->assertSee('Aucun groupe')->wait(0.6);

    $choice = '#person-groups-'.$anna->id.'-choice';
    $pick = fn (string $label) => $page->script("() => { const o = [...document.querySelectorAll('[role=option]')].find((e) => e.textContent.trim() === '{$label}'); o.click(); }");
    $submit = "() => [...document.querySelectorAll('[data-test=side-panel] button')].find((b) => b.textContent.trim() === 'Ajouter').click()";

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    $page->script("() => document.querySelector('{$choice}').scrollIntoView()");
    $page->click($choice)->wait(0.3);
    $pick('Amis');
    $page->script($submit);
    $page->assertSee('Amis')->assertDontSee('Aucun groupe');

    $page->click($choice)->wait(0.3);
    $pick('Nouveau groupe…');
    $page->type('[aria-label="Nom du nouveau groupe"]', 'Collègues');
    $page->script($submit);
    $page->assertSee('Collègues');

    // Retrait : le bouton fait au moins 44 px sur téléphone, le groupe disparaît de la page rechargée.
    $remove = '[aria-label="Retirer Anna Lambert du groupe Amis"]';
    expect($page->script("() => document.querySelector('{$remove}').getBoundingClientRect().height"))->toBeGreaterThanOrEqual(44);
    $page->click($remove)->wait(0.5);
    expect($page->script("() => document.querySelector('{$remove}')"))->toBeNull();
    $page->assertSee('Collègues')->assertNoJavaScriptErrors();
});
