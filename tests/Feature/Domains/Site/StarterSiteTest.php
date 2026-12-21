<?php

declare(strict_types=1);

use App\Domains\Access\Public\Actions\CreateWeddingAsPlatformAdmin;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Core\Public\Actions\CreateWedding;
use App\Domains\Core\Public\Data\NewWeddingInput;
use App\Domains\Core\Public\Events\WeddingCreated;
use App\Domains\Site\Internal\SitePage;
use App\Domains\Site\Internal\StarterSite;
use App\Domains\Site\Public\Actions\ApplyStarterSite;
use App\Domains\Site\Public\Actions\SaveSiteDraft;
use App\Domains\Site\Public\Queries\ReadSiteDraft;
use App\Models\User;
use App\Support\Blocks\BlockSchema;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Support\Facades\Event;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 39a3 : tout nouveau mariage reçoit le site de départ (modèle n° 1) par l'événement `WeddingCreated`, écrit par
 * `SaveSiteDraft` (jamais en direct, m399). Test A/B : créer `charlie` ne touche ni `alpha` ni `bravo`.
 */

function inWeddingContext(Wedding $wedding, Closure $callback): mixed
{
    return app(WeddingContext::class)->run($wedding, $callback);
}

it('gives a wedding created by CreateWedding a valid starter draft', function (): void {
    $wedding = app(CreateWedding::class)(new NewWeddingInput('charlie', 'Léa', 'Marc', '2027-06-13'));

    $draft = inWeddingContext($wedding, fn () => app(ReadSiteDraft::class)('home'));

    expect($draft)->not->toBeNull()
        ->and($draft->fr->content)->toHaveCount(2)
        ->and($draft->fr->content[0]->props->column1[0]->type)->toBe('accueil');
});

it('gives a wedding created from the console a starter draft too', function (): void {
    $admin = User::factory()->platformAdmin()->create();
    $wedding = app(CreateWeddingAsPlatformAdmin::class)($admin, new NewWeddingInput('delta', 'Léa', 'Marc', null));

    expect(inWeddingContext($wedding, fn () => SitePage::query()->where('slug', 'home')->count()))->toBe(1);
});

it('writes the starter through SaveSiteDraft, so the sanitizer and the schema version apply', function (): void {
    $wedding = app(CreateWedding::class)(new NewWeddingInput('echo', 'Léa', 'Marc', null));

    $page = inWeddingContext($wedding, fn () => SitePage::query()->where('slug', 'home')->firstOrFail());

    expect($page->schema_version)->toBe(app(BlockSchema::class)->version())
        ->and(json_decode($page->draft, true))->toHaveKey('fr');
});

it('does not overwrite an existing home page', function (): void {
    $wedding = Wedding::factory()->create(['slug' => 'foxtrot']);

    $applied = inWeddingContext($wedding, function (): array {
        $first = app(ApplyStarterSite::class)();
        $second = app(ApplyStarterSite::class)();

        return [$first, $second, SitePage::query()->count()];
    });

    expect($applied)->toBe([true, false, 1]);
});

it('isolates tenants: creating a wedding touches neither A nor B', function (): void {
    $ab = TenantAB::fresh();
    $count = fn (Wedding $w): int => inWeddingContext($w, fn () => SitePage::query()->count());

    expect([$count($ab->a), $count($ab->b)])->toBe([0, 0]);

    $charlie = app(CreateWedding::class)(new NewWeddingInput('hotel', 'Léa', 'Marc', null));

    expect([$count($ab->a), $count($ab->b), $count($charlie)])->toBe([0, 0, 1]);
});

it('writes the starter exactly as SaveSiteDraft would, and never saves the page itself (m399)', function (): void {
    $wedding = app(CreateWedding::class)(new NewWeddingInput('golf', 'Léa', 'Marc', null));

    [$home, $reference] = inWeddingContext($wedding, function (): array {
        app(SaveSiteDraft::class)('reference', StarterSite::json());

        return [SitePage::query()->where('slug', 'home')->firstOrFail(), SitePage::query()->where('slug', 'reference')->firstOrFail()];
    });

    expect($home->draft)->toBe($reference->draft)
        ->and($home->schema_version)->toBe($reference->schema_version);

    $source = (string) file_get_contents((new ReflectionClass(ApplyStarterSite::class))->getFileName());

    expect($source)->toContain('SaveSiteDraft')
        ->not->toContain('updateOrCreate')
        ->not->toContain('::create(')
        ->not->toContain('->save(');
});

it('cancels the wedding creation when the starter listener fails', function (): void {
    Event::listen(WeddingCreated::class, function (): void {
        throw new RuntimeException('listener failed');
    });

    expect(fn () => app(CreateWedding::class)(new NewWeddingInput('hotel2', 'Léa', 'Marc', null)))->toThrow(RuntimeException::class, 'listener failed')
        ->and(Wedding::query()->where('slug', 'hotel2')->exists())->toBeFalse();
});

it('restores the context of the calling wedding after creating another one', function (): void {
    $ab = TenantAB::fresh();

    $after = app(WeddingContext::class)->run($ab->a, function (): string {
        app(CreateWedding::class)(new NewWeddingInput('india', 'Léa', 'Marc', null));

        return app(WeddingContext::class)->id();
    });

    expect($after)->toBe($ab->a->id);
});
