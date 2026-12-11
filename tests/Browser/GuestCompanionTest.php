<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Models\User;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 32d : l'accompagnant saisi sur l'écran « Répondre », dans un vrai navigateur à 375 px. Lancé par `composer test:browser`.
 */

beforeEach(function (): void {
    $ab = TenantAB::fresh();
    $ab->actAsA();
    pest()->browser()->withHost($ab->a->slug.'.'.config('hosts.guest_domain'));

    $ceremony = Event::factory()->create(['name' => 'Cérémonie', 'starts_at' => '2027-06-12 15:00']);
    $household = Household::factory()->create(['name' => 'Famille Martin']);
    $this->anna = Person::factory()->create(['first_name' => 'Anouk', 'household_id' => $household->id, 'plus_one_allowed' => true]);
    $group = Group::factory()->create(['name' => 'Famille']);
    $group->people()->attach([$this->anna->id]);
    app(InviteGroupToEvent::class)($ceremony->id, $group->id);
    app(IssueInvitationLink::class)(User::factory()->create(), $household->id);
    $this->entry = '/i/'.basename((string) parse_url((string) app(RevealInvitationLink::class)($household->id), PHP_URL_PATH));
    $this->ab = $ab;
    $ab->actAsA();
});

it('adds a companion on a phone, shows them in the recap with yes proposed, then lets the guest come alone', function (): void {
    $page = visit($this->entry)->on()->mobile()->resize(375, 812);
    $page->click('a[href="/repondre"]')->assertSee('Anouk, venez-vous accompagné(e) ?')->assertNoJavaScriptErrors();

    expect($page->script('() => /rsvp|\\+1/i.test(document.body.innerText)'))->toBeFalse()
        ->and($page->script("() => Math.min(...[...document.querySelectorAll('[data-test=companion-yes], [data-test=companion-no]')].map((el) => el.getBoundingClientRect().height))"))->toBeGreaterThanOrEqual(48);

    $page->click('[data-test=companion-yes]')->fill('[data-test=companion-first-name]', 'Paul')->click('[data-test=companion-save]')->assertSee('Paul');
    $page->assertNoJavaScriptErrors();

    expect($page->script("() => [...document.querySelectorAll('[data-test=rsvp-toggle]')].map((el) => el.getAttribute('aria-checked'))"))->toBe(['true', 'true'])
        ->and($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    $this->ab->actAsA();
    expect(Person::query()->where('plus_one_of', $this->anna->id)->value('first_name'))->toBe('Paul');

    $page->click('[data-test=companion-no]')->click('[data-test=companion-save]');
    $page->assertDontSee('Paul');

    $this->ab->actAsA();
    expect(Person::query()->where('plus_one_of', $this->anna->id)->exists())->toBeFalse();
});
