<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 57c : le panneau des foyers proposés dans un vrai navigateur, à 1280 px et 375 px : une proposition à la fois,
 * titre de la page et pagination du panneau à l'écran sans défilement de la page (règle 55c3), déplacement d'une personne
 * puis regroupement.
 */

function suggestedHousehold(string $name, string $first, string $address, ?string $last = null): Household
{
    $household = Household::factory()->create(['name' => $name, 'address' => $address]);
    Person::factory()->create(['first_name' => $first, 'last_name' => $last ?? $name, 'household_id' => $household->id]);

    return $household;
}

beforeEach(function (): void {
    pest()->browser()->withHost(config('hosts.app'));

    $this->ab = $ab = TenantAB::fresh();
    $ab->actAsA();
    $user = Membership::factory()->create()->user;
    suggestedHousehold('Gaillard', 'Paul', 'Avenue de la Gare 7, 1800 Vevey');
    suggestedHousehold('Gaillard-Léa', 'Léa', 'avenue de la gare 7 - 1800 VEVEY', last: 'Gaillard');
    suggestedHousehold('Rochat', 'Anne', 'Chemin des Vignes 12, Cully');
    suggestedHousehold('Rochat-Jean', 'Jean', 'chemin des vignes 12 cully', last: 'Rochat');
    $ab->actAsA();

    $this->actingAs($user);
});

it('shows one proposal at a time with title and pagination in view, then merges it', function (int $width, int $height): void {
    $page = visit('/w/alpha/guests')->on()->desktop()->resize($width, $height);
    $inView = '() => ["h1", "nav[aria-label=\"Propositions de foyers\"]"].every((selector) => { const box = document.querySelector(selector).getBoundingClientRect(); return box.top >= 0 && box.bottom <= window.innerHeight; })';

    $page->assertSee('Regroupements de foyers proposés : 2')
        ->assertSee('Proposition 1 sur 2')
        ->assertNoJavaScriptErrors()
        ->screenshot(false, '57c-panel-'.$width);

    expect($page->script($inView))->toBeTrue();

    $page->click('[aria-label="Proposition suivante"]')->assertSee('Proposition 2 sur 2');
    $page->click('[aria-label="Proposition précédente"]')->click('button:has-text("Regrouper")')
        ->assertSee('Regroupements de foyers proposés : 1')
        ->assertNoJavaScriptErrors();
})->with([[1280, 800], [375, 812]]);

// Noms de famille identiques (voir `beforeEach`) : « Tout accepter » saute les foyers aux noms différents (57b, S1).
it('accepts every proposal at once and shows the result', function (int $width, int $height): void {
    $page = visit('/w/alpha/guests')->on()->desktop()->resize($width, $height);

    $page->click('button:has-text("Tout accepter")')->assertDontSee('Regroupements de foyers proposés')
        ->assertSee('2 regroupés')
        ->assertNoJavaScriptErrors()
        ->screenshot(false, '57c-result-'.$width);
})->with([[1280, 800], [375, 812]]);

it('moves a person to the other household of the proposal', function (): void {
    // Gaillard garde une personne : un foyer vidé par le déplacement disparaît de la proposition (57b).
    $this->ab->inA(fn () => Person::factory()->create(['first_name' => 'Marc', 'last_name' => 'Gaillard', 'household_id' => Household::query()->where('name', 'Gaillard')->firstOrFail()->id]));
    $page = visit('/w/alpha/guests')->on()->desktop()->resize(1280, 800);

    $page->select('[aria-label="Déplacer Paul vers un autre foyer"]', 'Gaillard-Léa')
        ->wait(1)
        ->assertNoJavaScriptErrors();

    $leaIncludesPaul = '() => [...document.querySelectorAll("section[aria-labelledby=household-suggestions-title] li > span.font-medium")].find((name) => name.textContent === "Gaillard-Léa").parentElement.textContent.includes("Paul")';

    expect($page->script($leaIncludesPaul))->toBeTrue();
});
