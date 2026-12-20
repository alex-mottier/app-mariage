<?php

declare(strict_types=1);

use App\Domains\Access\Internal\AccountInvitation;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\IssueAccessLink;
use App\Domains\Access\Public\MembershipPreset;
use App\Models\User;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 22c2 : la page « Accepter » dans un vrai navigateur, à 375 px et 1280 px. Ouvrir la page n'use rien ; le bouton
 * consomme le lien ; un lien déjà utilisé mène à la page de refus. Lancé par `composer test:browser`.
 */

beforeEach(function (): void {
    pest()->browser()->withHost(config('hosts.app'));

    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();
    $issuer = Membership::factory()->create()->user;
    $this->ab->actAsA();
    $this->token = app(IssueAccessLink::class)($issuer, MembershipPreset::CoOrganizer, new DateInterval('P1D'))->token;
    $this->newcomer = User::factory()->create();
});

it('shows the accept page, consumes nothing on open, and enters the wedding on accept', function (int $width, int $height): void {
    $this->actingAs($this->newcomer);

    $page = visit('/invitation/'.$this->token)->on()->desktop()->resize($width, $height);

    $page->assertSee('Vous êtes invité à rejoindre un mariage')
        ->assertSee('Accepter')
        ->assertNoJavaScriptErrors()
        ->screenshot(true, 'accept-'.$width);

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue()
        ->and($this->ab->inA(fn () => AccountInvitation::query()->whereNotNull('consumed_at')->count()))->toBe(0);

    $page->click('Accepter')
        ->assertPathBeginsWith('/w/alpha')
        ->assertNoJavaScriptErrors();

    expect($this->ab->inA(fn () => AccountInvitation::query()->whereNotNull('consumed_at')->count()))->toBe(1);

    $this->actingAs(User::factory()->create());
    $again = visit('/invitation/'.$this->token)->on()->desktop()->resize($width, $height);
    $again->click('Accepter')
        ->assertSee('Ce lien ne peut pas être utilisé')
        ->assertNoJavaScriptErrors()
        ->screenshot(true, 'refus-'.$width);
})->with([[1280, 800], [375, 812]]);
