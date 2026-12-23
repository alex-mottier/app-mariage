<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Domains\Core\Internal\Event;
use App\Domains\Core\Public\Actions\CreateWedding;
use App\Domains\Core\Public\Data\NewWeddingInput;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Contrôleur de test (tâche 70) taillé comme `Admin\CreateWeddingController` : il reçoit l'action par son constructeur,
 * donc le routeur le garde sur la route (`Route::$controller`) tant que personne n'appelle `flushController()`.
 * Rend le slug créé et les événements de base écrits dans ce mariage.
 */
final readonly class CreateWeddingProbe
{
    public function __construct(private CreateWedding $create) {}

    public function __invoke(Request $request): JsonResponse
    {
        $wedding = ($this->create)(new NewWeddingInput($request->string('slug')->toString(), 'Léa', 'Marc'));

        return response()->json([
            'slug' => $wedding->slug,
            'events' => app(WeddingContext::class)->run($wedding, fn (): array => Event::query()->orderBy('name')->pluck('name')->all()),
        ]);
    }
}
