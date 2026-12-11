<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\Attendance;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Models\User;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 32b : l'écran « Répondre » dans un vrai navigateur (Chromium sans tête) à 375 px : deux gestes, cibles et texte
 * lisibles, pas de mot « RSVP », et l'historique du navigateur ne réaffiche aucun prénom après « Ce n'est pas vous ? » (m121).
 * Lancé par `composer test:browser` ; hors de `php artisan test` (il exige Chromium).
 */

beforeEach(function (): void {
    $ab = TenantAB::fresh();
    $ab->actAsA();
    $wedding = $ab->a;
    pest()->browser()->withHost($wedding->slug.'.'.config('hosts.guest_domain'));

    $ceremony = Event::factory()->create(['name' => 'Cérémonie', 'starts_at' => '2027-06-12 15:00']);
    $dinner = Event::factory()->create(['name' => 'Repas', 'starts_at' => '2027-06-12 19:00']);
    $household = Household::factory()->create(['name' => 'Famille Martin']);
    $anna = Person::factory()->create(['first_name' => 'Anouk', 'household_id' => $household->id]);
    $ben = Person::factory()->create(['first_name' => 'Benoît', 'household_id' => $household->id]);
    $family = Group::factory()->create(['name' => 'Famille']);
    $family->people()->attach([$anna->id, $ben->id]);
    app(InviteGroupToEvent::class)($ceremony->id, $family->id);
    app(InviteGroupToEvent::class)($dinner->id, $family->id);
    app(IssueInvitationLink::class)(User::factory()->create(), $household->id);
    $this->entry = '/i/'.basename((string) parse_url((string) app(RevealInvitationLink::class)($household->id), PHP_URL_PATH));
    $this->ab = $ab;
    $ab->actAsA();
});

it('answers in two taps at 375 px with large, readable controls and no RSVP word', function (): void {
    $page = visit($this->entry)->on()->mobile()->resize(375, 812);
    $page->assertSee('Bonjour')->click('a[href="/repondre"]')->assertSee('Tout est bon, envoyer')->assertNoJavaScriptErrors();

    expect($page->script("() => [...document.querySelectorAll('[data-test=rsvp-toggle]')].map((el) => el.getAttribute('aria-checked'))"))->toBe(['true', 'true', 'true', 'true'])
        ->and($page->script("() => Math.min(...[...document.querySelectorAll('[data-test=rsvp-toggle], [data-test=rsvp-send]')].map((el) => el.getBoundingClientRect().height))"))->toBeGreaterThanOrEqual(48)
        ->and($page->script("() => Math.min(...[...document.querySelectorAll('[data-test=rsvp-toggle], [data-test=rsvp-send], main p')].map((el) => parseFloat(getComputedStyle(el).fontSize)))"))->toBeGreaterThanOrEqual(18)
        ->and($page->script('() => /rsvp/i.test(document.body.innerText)'))->toBeFalse()
        ->and($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    // Premier geste : changer une réponse ; second geste : envoyer.
    $page->click('section:first-of-type li:first-child [data-test=rsvp-toggle]');
    expect($page->script("() => document.querySelector('section li [data-test=rsvp-toggle]').getAttribute('aria-checked')"))->toBe('false');
    $page->click('[data-test=rsvp-send]')->assertSee('Merci, vos réponses sont enregistrées');

    $this->ab->actAsA();

    expect(Attendance::query()->count())->toBe(4)
        ->and(Attendance::query()->where('status', 'no')->count())->toBe(1);
});

it('shows no first name with the back button after "not you" (m121)', function (): void {
    $page = visit($this->entry)->on()->mobile()->resize(375, 812);
    $page->click('a[href="/repondre"]')->assertSee('Anouk')->click('button:has-text("Ce n’est pas vous ?")')->assertDontSee('Anouk');

    $page->script('() => history.back()');
    $page->script('() => new Promise((resolve) => setTimeout(resolve, 800))');

    expect($page->script('() => document.body.innerText.includes("Anouk") || document.body.innerText.includes("Benoît")'))->toBeFalse();
});
