<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Compliance\Public\Actions\PublishConsentText;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Domains\Guests\Public\Queries\HasRecordedAllergies;
use App\Models\User;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 34c : l'étape facultative des allergies de l'écran « Répondre », dans un vrai navigateur (Chromium sans tête) à 375 px :
 * case non pré-cochée, lien vers la confidentialité, champ vide avec « déjà renseigné », effacement, 429 sans page d'erreur brute.
 * Lancé par `composer test:browser` ; hors de `php artisan test` (il exige Chromium).
 */

beforeEach(function (): void {
    $ab = TenantAB::fresh();
    $ab->actAsA();
    pest()->browser()->withHost($ab->a->slug.'.'.config('hosts.guest_domain'));

    app(PublishConsentText::class)('health_allergies', 'Texte allergies v1');
    app(PublishConsentText::class)('health_on_behalf', 'Texte pour le compte de v1');

    $dinner = Event::factory()->create(['name' => 'Repas', 'starts_at' => '2027-06-12 19:00']);
    $household = Household::factory()->create(['name' => 'Famille Martin']);
    $adults = collect([
        Person::factory()->create(['first_name' => 'Anouk', 'household_id' => $household->id]),
        Person::factory()->create(['first_name' => 'Benoît', 'household_id' => $household->id]),
    ])->sortBy('id')->values();
    $this->referent = $adults[0];
    $this->other = $adults[1];
    $family = Group::factory()->create(['name' => 'Famille']);
    $family->people()->attach($adults->pluck('id')->all());
    app(InviteGroupToEvent::class)($dinner->id, $family->id);
    app(IssueInvitationLink::class)(User::factory()->create(), $household->id);
    $this->entry = '/i/'.basename((string) parse_url((string) app(RevealInvitationLink::class)($household->id), PHP_URL_PATH));
    $this->ab = $ab;
    $ab->actAsA();
});

it('shows an optional step with unticked box, the published text and the privacy link at 375 px', function (): void {
    $page = visit($this->entry)->on()->mobile()->resize(375, 812);
    $page->click('a[href="/repondre"]')->assertSee('Allergies et régime')->assertSee('Texte allergies v1')->assertNoJavaScriptErrors();

    expect($page->script("() => document.querySelector('[data-test=health-consent]').checked"))->toBeFalse()
        ->and($page->script("() => document.querySelector('[data-test=health-on-behalf]')"))->toBeNull()
        ->and($page->script("() => document.querySelector('[data-test=health-step] a').getAttribute('href')"))->toBe('/confidentialite')
        ->and($page->script("() => document.querySelector('[data-test=health-field]').value"))->toBe('')
        ->and($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    // Sans rien saisir, l'envoi reste un geste et n'écrit aucune allergie.
    $page->click('[data-test=rsvp-send]')->assertSee('Merci, vos réponses sont enregistrées');
    expect($this->ab->inA(fn () => app(HasRecordedAllergies::class)($this->referent->id)))->toBeFalse();
});

it('asks for the box before sending, then records, never shows the value back, and clears', function (): void {
    $page = visit($this->entry)->on()->mobile()->resize(375, 812);
    $page->click('a[href="/repondre"]')->assertSee('Allergies et régime');

    $page->fill('#health-'.$this->referent->id, 'Arachides')->click('[data-test=rsvp-send]')
        ->assertSee('Cochez la case d’accord');
    expect($this->ab->inA(fn () => app(HasRecordedAllergies::class)($this->referent->id)))->toBeFalse();

    // Une saisie pour une autre personne du foyer fait apparaître la seconde case, aussi décochée.
    $page->fill('#health-'.$this->other->id, 'Lactose');
    expect($page->script("() => document.querySelector('[data-test=health-on-behalf]').checked"))->toBeFalse();
    $page->check('[data-test=health-consent]')->click('[data-test=rsvp-send]')->assertSee('Cochez aussi la case');
    $page->check('[data-test=health-on-behalf]')->click('[data-test=rsvp-send]')->assertSee('Merci, vos réponses sont enregistrées');

    expect($this->ab->inA(fn () => [app(HasRecordedAllergies::class)($this->referent->id), app(HasRecordedAllergies::class)($this->other->id)]))->toBe([true, true])
        ->and($page->script("() => [...document.querySelectorAll('[data-test=health-field]')].every((el) => el.value === '')"))->toBeTrue()
        ->and($page->script("() => document.querySelectorAll('[data-test=health-saved]').length"))->toBe(2)
        ->and($page->script("() => document.body.innerHTML.includes('Arachides') || document.body.innerHTML.includes('Lactose')"))->toBeFalse()
        ->and($page->script("() => document.querySelector('[data-test=health-consent]').checked"))->toBeFalse();

    $page->click('button:has-text("pour '.$this->referent->first_name.'")')->assertSee('Sera effacé à l’envoi')->click('[data-test=rsvp-send]')->assertSee('Merci, vos réponses sont enregistrées');
    expect($this->ab->inA(fn () => app(HasRecordedAllergies::class)($this->referent->id)))->toBeFalse();
});

it('answers a 429 with a message instead of the raw error window, keeping what was typed', function (): void {
    config(['hosts.guest_health_rate_limit' => 1]);

    $page = visit($this->entry)->on()->mobile()->resize(375, 812);
    $page->click('a[href="/repondre"]')->assertSee('Allergies et régime');
    $page->fill('#health-'.$this->referent->id, 'Arachides')->check('[data-test=health-consent]')->click('[data-test=rsvp-send]')->assertSee('Merci, vos réponses sont enregistrées');

    $page->fill('#health-'.$this->referent->id, 'Noix')->check('[data-test=health-consent]')->click('[data-test=rsvp-send]')->assertSee('beaucoup d’envois');

    expect($page->script("() => document.querySelector('[data-test=health-field]') !== null && document.querySelector('#health-".$this->referent->id."').value"))->toBe('Noix')
        ->and($page->script("() => document.querySelector('iframe, dialog[open]')"))->toBeNull()
        ->and($page->script("() => document.body.innerText.includes('Too Many Requests')"))->toBeFalse();
});
