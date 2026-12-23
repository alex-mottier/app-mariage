<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Compliance\Public\Actions\PublishConsentText;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Domains\Guests\Public\Actions\RecordPersonHealth;
use App\Domains\Guests\Public\Data\PersonHealthInput;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 35c : les allergies sur l'écran des réponses, dans un vrai navigateur (historique Inertia chiffré compris), à 375 px et
 * 1280 px : lisibles, sans défilement horizontal, et « illisible » pour une valeur qui ne se déchiffre pas. Lancé par
 * `composer test:browser` (il exige `pnpm build` et Chromium).
 */

beforeEach(function (): void {
    pest()->browser()->withHost(config('hosts.app'));

    $ab = TenantAB::fresh();
    $ab->actAsA();
    $user = Membership::factory()->create()->user;
    $event = Event::factory()->create(['name' => 'Cérémonie', 'starts_at' => '2027-06-12 15:00']);
    $household = Household::factory()->create(['name' => 'Famille Martin']);
    $marie = Person::factory()->create(['first_name' => 'Marie', 'last_name' => 'Martin', 'household_id' => $household->id]);
    $paul = Person::factory()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'household_id' => $household->id]);
    $lea = Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Martin', 'household_id' => $household->id]);
    $group = Group::factory()->create(['name' => 'Famille']);
    $group->people()->attach([$marie->id, $paul->id, $lea->id]);
    app(InviteGroupToEvent::class)($event->id, $group->id);

    $text = app(PublishConsentText::class)('health_allergies', 'Texte allergies');
    app(PublishConsentText::class)('health_on_behalf', 'Texte pour le compte de');
    app(RecordPersonHealth::class)($marie->id, new PersonHealthInput('Arachides, fruits à coque', true, $text->id));
    app(RecordPersonHealth::class)($paul->id, new PersonHealthInput('Gluten', true, $text->id));
    DB::table('person_health')->where('person_id', $paul->id)->update(['allergies' => 'not-a-valid-payload']);

    $this->event = $event;
    Gate::define('guests.health.view', fn (): bool => true);
    $ab->actAsA();
    $this->actingAs($user);
});

it('shows the allergies, and unreadable for a broken value, without sideways scrolling', function (int $width, int $height): void {
    $page = visit('/w/alpha/events/'.$this->event->id.'/responses')->on()->desktop()->resize($width, $height);

    $page->assertSee('Allergies : Arachides, fruits à coque')
        ->assertSee('Allergies : illisible')
        ->assertSee('Léa Martin')
        ->assertNoJavaScriptErrors()
        ->screenshot(true, '35c-allergies-'.$width);

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
})->with([[1280, 900], [375, 812]]);
