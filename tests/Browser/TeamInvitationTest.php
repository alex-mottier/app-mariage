<?php

declare(strict_types=1);

use App\Domains\Access\Internal\AccountInvitation;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 55c2a : l'écran Équipe invite un co-organisateur et liste les liens en attente, dans un vrai navigateur, à 1280 px et à
 * 375 px, sans défilement latéral. Lancé par `composer test:browser`.
 */

beforeEach(function (): void {
    pest()->browser()->withHost(config('hosts.app'));

    $this->ab = TenantAB::fresh();
    $this->couple = User::factory()->create(['name' => 'Léa Morel', 'email' => 'lea@example.test']);
    $this->ab->inA(function (): void {
        Membership::factory()->create(['user_id' => $this->couple->id, 'person_id' => Person::factory()->create(['first_name' => 'Léa', 'last_name' => 'Morel'])->id]);

        $invitation = new AccountInvitation;
        $invitation->forceFill([
            'token_hash' => hash('sha256', 'browser-test'),
            'preset' => MembershipPreset::CoOrganizerWithBudget,
            'expires_at' => Date::now()->addDays(3),
            'created_by' => $this->couple->id,
        ])->save();
    });
    $this->actingAs($this->couple);
});

it('lists the pending link and shows a new link once', function (int $width, int $height): void {
    $page = visit('/w/alpha/team')->on()->desktop()->resize($width, $height);

    $page->assertSee('Inviter un co-organisateur')
        ->assertSee('Liens en attente')
        ->assertSee('Co-organisateur (budget compris)')
        ->assertNoJavaScriptErrors()
        ->screenshot(false, '55c2a-equipe-'.$width)
        ->click('[data-test=team-invite-create]')
        ->assertSee('Copiez ce lien maintenant')
        ->assertPresent('[data-test=team-invite-url]')
        ->assertNoJavaScriptErrors()
        ->screenshot(false, '55c2a-equipe-lien-'.$width);

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
})->with([[1280, 800], [375, 812]]);
