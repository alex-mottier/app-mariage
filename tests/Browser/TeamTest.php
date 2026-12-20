<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Permission;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 55b2c : l'écran Équipe dans un vrai navigateur, à 375 px et 1280 px : la liste, la confirmation de retrait, le retrait,
 * et le refus de retrait quand les droits de la cible ont changé entre l’affichage et le clic. Lancé par `composer test:browser`.
 */

beforeEach(function (): void {
    pest()->browser()->withHost(config('hosts.app'));

    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();

    $this->couple = User::factory()->create(['name' => 'Léa Morel', 'email' => 'lea@example.test']);
    Membership::factory()->create(['user_id' => $this->couple->id, 'person_id' => Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Morel'])->id]);
    $this->partner = User::factory()->create(['name' => 'Marc Dupont', 'email' => 'marc@example.test']);
    $this->partnerMembership = Membership::factory()->create(['user_id' => $this->partner->id]);
    $this->witness = User::factory()->create(['name' => 'Chris Témoin', 'email' => 'chris@example.test']);
    Membership::factory()->coOrganizer()->create(['user_id' => $this->witness->id]);
    $this->ab->actAsA();
});

it('lists the team, asks for confirmation and removes a member without sideways scrolling', function (int $width, int $height): void {
    $this->actingAs($this->couple);

    $page = visit('/w/alpha/team')->on()->desktop()->resize($width, $height);

    $page->assertSee('Chris Témoin')
        ->assertSee('chris@example.test')
        ->assertSee('Co-organisateur')
        ->assertNoJavaScriptErrors()
        ->screenshot(true, 'team-liste-'.$width);

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    $page->click('[aria-label="Retirer Chris Témoin de l’équipe"]')
        ->assertSee('Retirer Chris Témoin de l’équipe ?')
        ->screenshot(true, 'team-confirmation-'.$width)
        ->click('Retirer de l’équipe')
        ->assertDontSee('chris@example.test')
        ->assertNoJavaScriptErrors();

    expect($this->ab->inA(fn () => Membership::query()->where('user_id', $this->witness->id)->exists()))->toBeFalse();
})->with([[1280, 900], [375, 812]]);

it('shows the refused-removal message when the target gained a right after the page was loaded', function (int $width, int $height): void {
    $manager = User::factory()->create(['name' => 'Gestionnaire Démo', 'email' => 'gestion@example.test']);
    $witnessPerson = Person::factory()->create();
    $this->ab->inA(function () use ($manager, $witnessPerson): void {
        $person = Person::factory()->create();
        Membership::factory()->coOrganizer()->create(['user_id' => $manager->id, 'person_id' => $person->id]);
        Grant::factory()->forPerson($person)->permission(Permission::TeamManage)->create();
        Membership::query()->where('user_id', $this->witness->id)->update(['person_id' => $witnessPerson->id]);
    });
    $this->actingAs($manager);

    $page = visit('/w/alpha/team')->on()->desktop()->resize($width, $height);

    $page->assertSee('Chris Témoin');

    // The witness gains a right the manager does not hold after the page was loaded: the removal is refused (not_held, m242).
    $this->ab->inA(fn () => Grant::factory()->forPerson($witnessPerson)->permission(Permission::WeddingExport)->create());

    $page->click('[aria-label="Retirer Chris Témoin de l’équipe"]')
        ->click('Retirer de l’équipe')
        ->assertSee('Retrait impossible')
        ->assertSee('Retrait refusé')
        ->assertNoJavaScriptErrors()
        ->screenshot(false, 'team-retrait-refuse-'.$width);

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue()
        ->and($this->ab->inA(fn () => Membership::query()->where('user_id', $this->witness->id)->exists()))->toBeTrue();
})->with([[1280, 900], [375, 812]]);

it('shows the team menu entry with a group icon, in the sidebar and in the phone sheet', function (int $width, int $height): void {
    $this->actingAs($this->couple);

    $page = visit('/w/alpha/team')->on()->desktop()->resize($width, $height);

    if ($width < 768) {
        $page->click('Plus')->wait(0.4);
    }

    $page->assertSee('Équipe')->assertNoJavaScriptErrors()->screenshot(true, 'team-menu-icone-'.$width);

    expect($page->script('() => [...document.querySelectorAll("a[href$=\"/team\"] svg")].some((svg) => svg.classList.contains("lucide-users-round"))'))->toBeTrue();
})->with([[1280, 900], [375, 812]]);
