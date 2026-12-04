<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 18e : épingler et désépingler passent par POST (`/w/{wedding}/pin`, `/unpin`), dans le groupe d'un mariage
 * (auth, wedding.context : sans appartenance, 404), via un FormRequest et une Action. Ouvrir une page d'un mariage
 * alimente les récents du compte (middleware, GET d'une page seulement).
 */

function pinUrl(string $slug, string $action = 'pin'): string
{
    return 'https://'.config('hosts.app')."/w/{$slug}/{$action}";
}

function pinnedAt(Wedding $wedding, User $user): mixed
{
    return app(WeddingContext::class)->run($wedding, fn () => Membership::query()->where('user_id', $user->id)->firstOrFail()->pinned_at);
}

function openedAt(Wedding $wedding, User $user): mixed
{
    return app(WeddingContext::class)->run($wedding, fn () => Membership::query()->where('user_id', $user->id)->firstOrFail()->last_opened_at);
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->userA = User::factory()->create();
    $this->userB = User::factory()->create();
    $this->ab->inA(fn () => Membership::factory()->create(['user_id' => $this->userA->id]));
    $this->ab->inB(fn () => Membership::factory()->create(['user_id' => $this->userB->id]));
});

describe('pin and unpin', function (): void {
    it('pins then unpins for the signed-in member, and redirects back', function (): void {
        $this->actingAs($this->userA)->from('https://'.config('hosts.app').'/weddings')->post(pinUrl('alpha'))
            ->assertRedirect('https://'.config('hosts.app').'/weddings');
        expect(pinnedAt($this->ab->a, $this->userA))->not->toBeNull();

        $this->actingAs($this->userA)->post(pinUrl('alpha', 'unpin'))->assertRedirect();
        expect(pinnedAt($this->ab->a, $this->userA))->toBeNull();
    });

    it('answers 404 to a member of A on the wedding B, and leaves B intact', function (): void {
        $this->ab->attackOverHttp(fn () => $this->actingAs($this->userA)->post(pinUrl('bravo')), expectedStatus: 404);
        $this->ab->attackOverHttp(fn () => $this->actingAs($this->userA)->post(pinUrl('bravo', 'unpin')), expectedStatus: 404);

        expect(pinnedAt($this->ab->b, $this->userB))->toBeNull();
    });

    it('does not pin for another account of the same wedding', function (): void {
        $other = User::factory()->create();
        $this->ab->inA(fn () => Membership::factory()->create(['user_id' => $other->id]));

        $this->actingAs($this->userA)->post(pinUrl('alpha'))->assertRedirect();

        expect(pinnedAt($this->ab->a, $other))->toBeNull();
    });

    it('ignores any account id sent by the client', function (): void {
        $other = User::factory()->create();
        $this->ab->inA(fn () => Membership::factory()->create(['user_id' => $other->id]));

        $this->actingAs($this->userA)->post(pinUrl('alpha'), ['user_id' => $other->id, 'user' => $other->id])->assertRedirect();

        expect(pinnedAt($this->ab->a, $other))->toBeNull()->and(pinnedAt($this->ab->a, $this->userA))->not->toBeNull();
    });

    it('redirects a visitor to the login page', function (): void {
        $this->post(pinUrl('alpha'))->assertRedirect();
        expect(pinnedAt($this->ab->a, $this->userA))->toBeNull();
    });

    it('is POST only', function (string $action): void {
        foreach (['get', 'put', 'patch', 'delete'] as $method) {
            $this->actingAs($this->userA)->{$method}(pinUrl('alpha', $action))->assertStatus(405);
        }
    })->with(['pin', 'unpin']);

    it('declares POST routes in the wedding group only, with the wedding guards', function (): void {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn (LaravelRoute $route): bool => in_array($route->getName(), ['wedding.pin', 'wedding.unpin'], true));

        expect($routes)->toHaveCount(2);

        foreach ($routes as $route) {
            expect($route->methods())->toBe(['POST'])
                ->and($route->gatherMiddleware())->toContain('auth', 'wedding.context');
        }
    });
});

describe('recents', function (): void {
    function inertiaGet(string $slug, array $headers = []): TestResponse
    {
        return test()->actingAs(test()->userA)->withHeaders($headers)->get('https://'.config('hosts.app')."/w/{$slug}");
    }

    it('records the opening of a wedding page for the account', function (): void {
        inertiaGet('alpha')->assertOk();

        expect(openedAt($this->ab->a, $this->userA))->not->toBeNull();
    });

    it('does not record a wedding that answered 404, nor one of someone else', function (): void {
        inertiaGet('bravo')->assertNotFound();

        expect(openedAt($this->ab->b, $this->userB))->toBeNull();
    });

    it('does not record a prefetch nor a partial reload', function (array $headers): void {
        inertiaGet('alpha', $headers);

        expect(openedAt($this->ab->a, $this->userA))->toBeNull();
    })->with([
        'prefetch' => [['Purpose' => 'prefetch']],
        'Sec-Purpose prefetch' => [['Sec-Purpose' => 'prefetch']],
        'Sec-Purpose with a prerender hint' => [['Sec-Purpose' => 'prefetch;anonymous-client-ip']],
        'partial reload' => [['X-Inertia' => 'true', 'X-Inertia-Partial-Data' => 'weddings', 'X-Inertia-Partial-Component' => 'dashboard']],
    ]);

    it('still serves the page, and reports the error, when the recent cannot be written', function (): void {
        $event = 'eloquent.updating: '.Membership::class;
        Event::listen($event, fn () => throw new RuntimeException('db down'));
        $reported = [];
        $this->app->make(ExceptionHandler::class)->reportable(function (RuntimeException $e) use (&$reported): void {
            $reported[] = $e->getMessage();
        });

        try {
            inertiaGet('alpha')->assertOk();
        } finally {
            Event::forget($event);
        }

        expect($reported)->toBe(['db down']);
    });

    it('does not record a POST on the wedding', function (): void {
        $this->actingAs($this->userA)->post(pinUrl('alpha'));

        expect(openedAt($this->ab->a, $this->userA))->toBeNull();
    });
});
