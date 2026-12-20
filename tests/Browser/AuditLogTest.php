<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Permission;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 55d : l'écran du journal d'audit dans un vrai navigateur, à 375 px et 1280 px, sans défilement latéral. Lancé par
 * `composer test:browser`.
 */

beforeEach(function (): void {
    pest()->browser()->withHost(config('hosts.app'));

    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();

    $this->couple = User::factory()->create(['name' => 'Léa Morel', 'email' => 'lea@example.test']);
    Membership::factory()->create(['user_id' => $this->couple->id, 'person_id' => Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Morel'])->id]);
    $this->ab->actAsA();
});

it('reads the sensitive actions as sentences without sideways scrolling', function (int $width, int $height): void {
    $this->ab->inA(function (): void {
        $guest = Person::factory()->create(['first_name' => 'Hugo', 'last_name' => 'Bernard']);
        $group = Group::factory()->create(['name' => 'Amis proches']);
        app(RecordAuditEvent::class)(AuditAction::GrantAdded, $this->couple, $group, ['permission' => Permission::GuestsView]);
        app(RecordAuditEvent::class)(AuditAction::GroupMemberAdded, $this->couple, $group, ['person_id' => $guest->id]);
        app(RecordAuditEvent::class)(AuditAction::GrantRefused, $this->couple, null, ['rule' => 'own_rights', 'permission' => Permission::BudgetView]);
    });
    $this->actingAs($this->couple);

    $page = visit('/w/alpha/audit-log')->on()->desktop()->resize($width, $height);

    $page->assertSee('Journal des actions')
        ->assertSee('Léa Morel a accordé le droit « voir les invités » à Amis proches.')
        ->assertSee('Léa Morel a ajouté Hugo Bernard au groupe Amis proches.')
        ->assertSee('on ne modifie pas ses propres droits')
        ->assertNoJavaScriptErrors()
        ->screenshot(true, '55d-journal-'.$width);

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
})->with([[1280, 900], [375, 812]]);

it('pages through the log without ever scrolling the page: title and pagination stay in view (55c3)', function (int $width, int $height): void {
    $this->ab->inA(function (): void {
        $this->travel(-1)->hour();
        app(RecordAuditEvent::class)(AuditAction::InvitationLinkRegenerated, $this->couple, null, []);
        $this->travelBack();

        for ($i = 0; $i < 24; $i++) {
            app(RecordAuditEvent::class)(AuditAction::InvitationLinkRevealed, $this->couple, null, []);
        }
    });
    $this->actingAs($this->couple);

    $page = visit('/w/alpha/audit-log')->on()->desktop()->resize($width, $height);
    $fits = '() => document.scrollingElement.scrollHeight <= window.innerHeight';
    $inView = '() => ["h1", "nav[aria-label]"].every((selector) => { const box = document.querySelector(selector).getBoundingClientRect(); return box.top >= 0 && box.bottom <= window.innerHeight; })';

    $page->assertDontSee('a régénéré')
        ->assertSee('Page 1 sur 3')
        ->assertDontSee('Voir plus')
        ->screenshot(false, '55c3-page-1-'.$width);

    expect($page->script($fits))->toBeTrue()->and($page->script($inView))->toBeTrue()
        ->and($page->script('() => document.querySelectorAll("ul[aria-label] li").length'))->toBe(10);

    $page->click('Suivant')
        ->assertSee('Page 2 sur 3')
        ->assertDontSee('a régénéré')
        ->assertQueryStringHas('cursor')
        ->assertNoJavaScriptErrors()
        ->screenshot(false, '55c3-page-2-'.$width);

    expect($page->script($fits))->toBeTrue()->and($page->script($inView))->toBeTrue()
        ->and($page->script('() => document.querySelectorAll("ul[aria-label] li").length'))->toBe(10)
        ->and($page->script('() => [...document.querySelectorAll("nav[aria-label] button, nav[aria-label] a")].filter((el) => ["Précédent", "Suivant"].includes(el.textContent) && !el.disabled).length'))->toBe(2);

    if ($width >= 768) {
        expect($page->script('() => document.querySelector("aside[aria-label]")?.getBoundingClientRect().top'))->toBe(0);
    }

    $page->click('Suivant')->assertSee('Page 3 sur 3')->assertSee('a régénéré');

    expect($page->script('() => document.querySelectorAll("ul[aria-label] li").length'))->toBe(5)
        ->and($page->script($fits))->toBeTrue();

    $page->click('Précédent')->click('Précédent')->assertSee('Page 1 sur 3')->assertDontSee('a régénéré');
})->with([[1280, 800], [375, 812]]);
