<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Domains\Guests\Public\Actions\SubmitRsvp;
use App\Domains\Guests\Public\Data\RsvpAnswerInput;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 35a : l'écran des réponses d'un événement dans un vrai navigateur, à 375 px et 1280 px : compteurs, liste filtrable,
 * historique d'un foyer, aucun défilement horizontal. Lancé par `composer test:browser` (il exige `pnpm build` et Chromium).
 */

beforeEach(function (): void {
    pest()->browser()->withHost(config('hosts.app'));

    $ab = TenantAB::fresh();
    $ab->actAsA();
    $user = Membership::factory()->create()->user;
    $ceremony = Event::factory()->create(['name' => 'Cérémonie', 'starts_at' => '2027-06-12 15:00']);
    $dinner = Event::factory()->create(['name' => 'Repas', 'starts_at' => '2027-06-12 19:00']);
    $martin = Household::factory()->create(['name' => 'Famille Martin']);
    $marie = Person::factory()->create(['first_name' => 'Marie', 'last_name' => 'Martin', 'household_id' => $martin->id]);
    $paul = Person::factory()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'household_id' => $martin->id]);
    $zeller = Person::factory()->create(['first_name' => 'Anouk', 'last_name' => 'Zeller']);
    $group = Group::factory()->create(['name' => 'Famille']);
    $group->people()->attach([$marie->id, $paul->id, $zeller->id]);

    foreach ([$ceremony, $dinner] as $event) {
        app(InviteGroupToEvent::class)($event->id, $group->id);
    }

    app(SubmitRsvp::class)($martin->id, [new RsvpAnswerInput($marie->id, $ceremony->id, true), new RsvpAnswerInput($paul->id, $ceremony->id, false)]);
    $this->ceremony = $ceremony;
    $ab->actAsA();

    $this->actingAs($user);
});

it('shows the counts, the list and the history of a household without sideways scrolling', function (int $width, int $height): void {
    $page = visit('/w/alpha/events/'.$this->ceremony->id.'/responses')->on()->desktop()->resize($width, $height);

    $page->assertSee('Marie Martin')
        ->assertSee('Anouk Zeller')
        ->assertSee('Sans réponse')
        ->assertNoJavaScriptErrors()
        ->screenshot(true, '35a-reponses-'.$width);

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    $page->click('[aria-label="Historique de Famille Martin"] >> nth=0')
        ->assertSee('Historique de Famille Martin')
        ->assertSee('Envoyé depuis le lien d’invitation')
        ->assertNoJavaScriptErrors()
        ->screenshot(true, '35a-historique-'.$width);

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
})->with([[1280, 900], [375, 812]]);
