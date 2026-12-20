<?php

declare(strict_types=1);

use App\Domains\Compliance\Internal\PlatformAuditEvent;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Core\Public\Actions\CreateWedding;
use App\Domains\Core\Public\Data\NewWeddingInput;
use App\Domains\Core\Public\Exceptions\InvalidWeddingInput;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\Support\Admin\ConsoleTotp;

/*
 * Tâche 22b2a (S5, S11, m291 à m294) : création d'un mariage depuis la console, notée dans le journal de la plateforme.
 */

function createUrl(): string
{
    return 'https://'.config('hosts.admin').'/weddings';
}

function createAdmin(): User
{
    $user = User::factory()->create();
    $user->forceFill(['is_platform_admin' => true])->save();
    ConsoleTotp::enrol($user);

    return $user;
}

function createSignedIn(mixed $test): User
{
    $admin = createAdmin();
    $test->actingAs($admin, 'admin')->withSession(ConsoleTotp::verifiedSession($admin));

    return $admin;
}

/** @return array<string, string> */
function createPayload(array $over = []): array
{
    return array_merge(['slug' => 'nouveau-mariage', 'partner_one' => 'Camille', 'partner_two' => 'Noor', 'wedding_date' => '2027-09-04'], $over);
}

it('creates a wedding and writes a platform audit event without first names', function (): void {
    $admin = createSignedIn($this);

    $this->post(createUrl(), createPayload())->assertRedirect();

    $wedding = Wedding::query()->where('slug', 'nouveau-mariage')->firstOrFail();
    $event = PlatformAuditEvent::query()->where('action', PlatformAuditAction::WeddingCreated)->firstOrFail();

    expect($event->context)->toBe(['wedding' => $wedding->id])
        ->and($event->user_id)->toBe($admin->id)
        ->and(json_encode($event->getAttributes()))->not->toContain('Camille')->not->toContain('Noor');
});

it('requires the platform admin guard', function (): void {
    $this->post(createUrl(), createPayload())->assertRedirect('https://'.config('hosts.admin').'/login');

    expect(Wedding::query()->where('slug', 'nouveau-mariage')->exists())->toBeFalse()
        ->and(PlatformAuditEvent::query()->count())->toBe(0);
});

it('renders a taken or reserved slug as a validation error and writes nothing', function (string $slug): void {
    createSignedIn($this);
    $this->post(createUrl(), createPayload())->assertRedirect();
    $before = PlatformAuditEvent::query()->count();

    $this->post(createUrl(), createPayload(['slug' => $slug]))->assertSessionHasErrors('slug');

    expect(PlatformAuditEvent::query()->count())->toBe($before);
})->with(['taken' => 'nouveau-mariage', 'reserved' => 'admin', 'shape' => 'Pas Valide']);

it('rejects first names made only of Unicode spaces or without a letter', function (string $name): void {
    createSignedIn($this);

    $this->post(createUrl(), createPayload(['partner_one' => $name]))->assertSessionHasErrors('partner_one');

    expect(Wedding::query()->where('slug', 'nouveau-mariage')->exists())->toBeFalse();
})->with(['nbsp alone' => "\u{00A0}", 'ideographic space' => "\u{3000}\u{3000}", 'digits' => '1234', 'dash' => '---']);

it('strips Unicode spaces around a first name', function (): void {
    $wedding = app(CreateWedding::class)(new NewWeddingInput('trim-test', "\u{00A0} Léa\u{3000}", 'Marc'));

    expect($wedding->partner_one)->toBe('Léa');
});

it('throws on a non-breaking space alone in CreateWedding', function (): void {
    expect(fn () => app(CreateWedding::class)(new NewWeddingInput('nbsp-test', "\u{00A0}", 'Marc')))->toThrow(InvalidWeddingInput::class);
});

it('encrypts the Inertia history on a console page', function (): void {
    createSignedIn($this);

    $this->get('https://'.config('hosts.admin').'/')->assertOk()->assertSee('"encryptHistory":true', false);
});

it('puts the first name error under the faulty field (m296)', function (string $field, string $value): void {
    createSignedIn($this);

    $this->post(createUrl(), createPayload([$field => $value]))
        ->assertSessionHasErrors($field)
        ->assertSessionDoesntHaveErrors(array_values(array_diff(['partner_one', 'partner_two', 'slug'], [$field])));
})->with([
    'second partner' => ['partner_two', '1234'],
    'first partner' => ['partner_one', '---'],
]);

it('puts the date error under the date field', function (): void {
    createSignedIn($this);

    $this->post(createUrl(), createPayload(['wedding_date' => '2027-02-30']))->assertSessionHasErrors('wedding_date');

    expect(Wedding::query()->where('slug', 'nouveau-mariage')->exists())->toBeFalse();
});

it('goes back to the list with a message after a creation', function (): void {
    createSignedIn($this);

    $this->post(createUrl(), createPayload(['wedding_date' => '']))
        ->assertRedirect(route('admin.weddings'));

    expect(Wedding::query()->where('slug', 'nouveau-mariage')->value('wedding_date'))->toBeNull();
});

it('serves the new wedding form to a platform admin only', function (): void {
    $url = 'https://'.config('hosts.admin').'/weddings/new';

    $this->get($url)->assertRedirect('https://'.config('hosts.admin').'/login');

    createSignedIn($this);

    $this->get($url)->assertOk()->assertSee('"component":"weddings-new"', false);
});

it('encrypts the Inertia history on every console page behind the guard (m307)', function (): void {
    createSignedIn($this);
    (new Wedding(['slug' => 'lea-et-marc', 'partner_one' => 'Léa', 'partner_two' => 'Marc']))->save();

    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => $route->getDomain() === config('hosts.admin') && in_array('GET', $route->methods(), true)
            && in_array(EnsurePlatformAdmin::class, $route->gatherMiddleware(), true));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $this->get('https://'.config('hosts.admin').'/'.ltrim(str_replace('{slug}', 'lea-et-marc', $route->uri()), '/'))->assertOk()->assertSee('"encryptHistory":true', false);
    }
});
