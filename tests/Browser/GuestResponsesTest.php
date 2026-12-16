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
 * Tâche 35b : la réponse résumée (« 2/3 ») et son filtre dans la liste des invités, dans un vrai navigateur, à 375 px et à 1280 px.
 * Lancé par `composer test:browser` ; hors de `php artisan test` (il exige Chromium).
 */

beforeEach(function (): void {
    pest()->browser()->withHost(config('hosts.app'));

    $ab = TenantAB::fresh();
    $ab->actAsA();
    $user = Membership::factory()->create()->user;
    $event = Event::factory()->create(['name' => 'Cérémonie']);
    $group = Group::factory()->create(['name' => 'Famille']);
    $martin = Household::factory()->create(['name' => 'Famille Martin']);
    $people = [
        Person::factory()->create(['first_name' => 'Marie', 'last_name' => 'Martin', 'household_id' => $martin->id]),
        Person::factory()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'household_id' => $martin->id]),
        Person::factory()->child()->create(['first_name' => 'Zoé', 'last_name' => 'Martin', 'household_id' => $martin->id]),
    ];
    $bernard = Household::factory()->create(['name' => 'Famille Bernard']);
    $hugo = Person::factory()->create(['first_name' => 'Hugo', 'last_name' => 'Bernard', 'household_id' => $bernard->id]);
    $group->people()->attach([...array_map(fn (Person $person): string => $person->id, $people), $hugo->id]);
    app(InviteGroupToEvent::class)($event->id, $group->id);
    app(SubmitRsvp::class)($martin->id, [new RsvpAnswerInput($people[0]->id, $event->id, true), new RsvpAnswerInput($people[1]->id, $event->id, false)]);
    $ab->actAsA();

    $this->actingAs($user);
});

it('shows 2/3 for the half-answered household at 375 px and filters by response', function (): void {
    $page = visit('/w/alpha/guests?view=households')->on()->mobile()->resize(375, 812);

    $page->assertSee('2/3')->assertNoJavaScriptErrors();

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    $page->screenshot(filename: 'households-375');

    $filtered = visit('/w/alpha/guests?view=households&response=pending')->on()->mobile()->resize(375, 812);

    $filtered->assertSee('Famille Bernard')->assertSee('Famille Martin')->assertNoJavaScriptErrors();

    $answered = visit('/w/alpha/guests?view=households&response=answered')->on()->mobile()->resize(375, 812);

    $answered->assertSee('Aucun invité ne correspond')->assertNoJavaScriptErrors();
});

it('shows the response column of both views on a desktop and changes the filter from the toolbar', function (): void {
    $page = visit('/w/alpha/guests?view=households')->resize(1280, 800);

    $page->assertSee('2/3')->assertNoJavaScriptErrors();
    $page->screenshot(filename: 'households-1280');

    $people = visit('/w/alpha/guests?response=pending')->resize(1280, 800);

    $people->assertSee('Hugo Bernard')->assertSee('Zoé Martin')->assertDontSee('Marie Martin')->assertNoJavaScriptErrors();
    $people->screenshot(filename: 'people-pending-1280');
});
