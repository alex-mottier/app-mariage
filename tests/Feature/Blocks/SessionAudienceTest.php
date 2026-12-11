<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Actions\RevokeInvitationLink;
use App\Domains\Access\Public\Queries\RevealInvitationLink;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Blocks\BlockValidator;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Testing\TestResponse;
use Tests\Support\Blocks\DemoSite;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 38a (S8) : le filtre d'audience lit la SESSION du foyer (jamais la requête) et ses groupes. Un bloc réservé à un
 * groupe n'est ni dans le HTML ni dans `data-page` pour un visiteur anonyme, un foyer hors du groupe ou un foyer d'un
 * autre mariage ; toute page rendue pour un foyer est `no-store, private` ; chaque bloc n'envoie que ses réglages publics.
 */

function saHost(Wedding $wedding): string
{
    return 'https://'.$wedding->slug.'.'.config('hosts.guest_domain');
}

/** @return array<string, mixed> */
function saTitle(string $id, array $audience): array
{
    return ['type' => 'titre', 'props' => [
        'id' => $id, 'enabled' => true, 'audience' => $audience, 'reveal' => 'none',
        'text' => "Titre {$id}", 'level' => 'h2', 'align' => 'left',
    ]];
}

/** @param  list<string>  $groups */
function saAudience(string $kind, array $groups = []): array
{
    return ['kind' => $kind, 'groups' => array_map(fn (string $id): array => ['groupId' => $id], $groups)];
}

function saDocument(array $blocks): stdClass
{
    $section = ['type' => 'section', 'props' => [
        'id' => 's', 'enabled' => true, 'audience' => saAudience('public'), 'reveal' => 'none', 'name' => 'Secret editor label',
        'layout' => '1', 'gap' => 'md', 'spaceBefore' => 'md', 'spaceAfter' => 'md', 'background' => 'none', 'width' => 'centered',
        'mobileOrder' => 'normal', 'column1' => $blocks, 'column2' => [], 'column3' => [], 'column4' => [],
    ]];

    return app(BlockValidator::class)->assertValidJson((string) json_encode(['fr' => ['root' => ['props' => ['title' => 'Test']], 'content' => [$section], 'zones' => new stdClass]]));
}

/** @return array<string, mixed> */
function saPage(TestResponse $response): array
{
    preg_match('#<script[^>]*data-page="app"[^>]*>(.*?)</script>#s', (string) $response->getContent(), $match);

    return json_decode(html_entity_decode($match[1] ?? ''), true, flags: JSON_THROW_ON_ERROR);
}

/** @return list<string> ids des blocs feuilles rendus, dans l'ordre */
function saVisible(TestResponse $response): array
{
    $columns = saPage($response)['props']['blocks'][0]['columns'][0];

    return array_map(fn (array $block): string => $block['id'], $columns);
}

function saSignIn(Wedding $wedding, Household $household): void
{
    $token = app(WeddingContext::class)->run($wedding, function () use ($household): string {
        app(IssueInvitationLink::class)(User::factory()->create(), $household->id);

        return basename((string) parse_url((string) app(RevealInvitationLink::class)($household->id), PHP_URL_PATH));
    });
    test()->get(saHost($wedding).'/i/'.$token)->assertStatus(303);
}

beforeEach(function (): void {
    config(['inertia.ssr.enabled' => false]);
    DemoSite::registerSession();
    $this->ab = TenantAB::fresh();

    [$this->groupA, $this->otherA, $this->householdA, $this->outsiderA] = $this->ab->inA(function (): array {
        $group = Group::factory()->create(['name' => 'Famille']);
        $other = Group::factory()->create(['name' => 'Amis']);
        $household = Household::factory()->create();
        $outsider = Household::factory()->create();
        $group->people()->attach(Person::factory()->create(['household_id' => $household->id])->id);
        Person::factory()->create(['household_id' => $outsider->id]);

        return [$group, $other, $household, $outsider];
    });
    [$this->groupB, $this->householdB] = $this->ab->inB(function (): array {
        $group = Group::factory()->create(['name' => 'Famille B']);
        $household = Household::factory()->create();
        $group->people()->attach(Person::factory()->create(['household_id' => $household->id])->id);

        return [$group, $household];
    });

    app()->instance('tests.site-document', saDocument([
        saTitle('public', saAudience('public')),
        saTitle('guests', saAudience('guests')),
        saTitle('famille-a', saAudience('groups', [$this->groupA->id])),
        saTitle('amis-a', saAudience('groups', [$this->otherA->id])),
        saTitle('famille-b', saAudience('groups', [$this->groupB->id])),
    ]));
    $this->ab->actAsA();
});

it('shows only public blocks to an anonymous visitor, with no trace of the others in the payload', function (): void {
    $response = $this->get(saHost($this->ab->a).'/demo/session')->assertOk();

    expect(saVisible($response))->toBe(['public']);
    foreach ([$this->groupA->id, $this->groupB->id, 'Titre guests', 'Titre famille-a', 'Titre famille-b'] as $secret) {
        expect((string) $response->getContent())->not->toContain($secret);
    }
});

it('reads the audience from the household session and its groups', function (): void {
    saSignIn($this->ab->a, $this->householdA);

    expect(saVisible($this->get(saHost($this->ab->a).'/demo/session')->assertOk()))->toBe(['public', 'guests', 'famille-a']);
});

it('shows a household outside every group the public and guests blocks only', function (): void {
    saSignIn($this->ab->a, $this->outsiderA);

    expect(saVisible($this->get(saHost($this->ab->a).'/demo/session')->assertOk()))->toBe(['public', 'guests']);
});

it('never shows a household of A a block reserved to a group of B, and the reverse (A/B)', function (): void {
    saSignIn($this->ab->a, $this->householdA);
    $response = $this->get(saHost($this->ab->a).'/demo/session')->assertOk();

    expect(saVisible($response))->not->toContain('famille-b');
    expect((string) $response->getContent())->not->toContain($this->groupB->id);

    // Le foyer de B ne reçoit pas le bloc du groupe de A sur le site de B.
    app()->forgetInstance('tests.site-document');
    app()->instance('tests.site-document', saDocument([saTitle('famille-a', saAudience('groups', [$this->groupA->id])), saTitle('famille-b', saAudience('groups', [$this->groupB->id]))]));
    $this->flushSession();
    saSignIn($this->ab->b, $this->householdB);

    expect(saVisible($this->get(saHost($this->ab->b).'/demo/session')->assertOk()))->toBe(['famille-b']);
});

it('sends private, no-store on every page rendered for a household and for an anonymous visitor', function (): void {
    $anonymous = $this->get(saHost($this->ab->a).'/demo/session');
    saSignIn($this->ab->a, $this->householdA);
    $household = $this->get(saHost($this->ab->a).'/demo/session');

    foreach ([$anonymous, $household] as $response) {
        expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    }
});

it('sends only the public settings of each block', function (): void {
    saSignIn($this->ab->a, $this->householdA);
    $blocks = saPage($this->get(saHost($this->ab->a).'/demo/session'))['props']['blocks'];

    expect(array_keys($blocks[0]['props']))->not->toContain('name', 'enabled', 'audience', 'column1')
        ->and(array_keys($blocks[0]['columns'][0][0]['props']))->toBe(['id', 'reveal', 'text', 'level', 'align']);
});

it('asks the browser to clear its history when the session identity is withdrawn (m162)', function (): void {
    saSignIn($this->ab->a, $this->householdA);
    $this->ab->actAsA();
    app(RevokeInvitationLink::class)(User::factory()->create(), $this->householdA->id);

    $response = $this->get(saHost($this->ab->a).'/demo/session')->assertOk();

    expect(saPage($response)['clearHistory'] ?? false)->toBeTrue()
        ->and(saVisible($response))->toBe(['public']);
});
