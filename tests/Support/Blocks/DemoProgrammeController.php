<?php

declare(strict_types=1);

namespace Tests\Support\Blocks;

use App\Http\Controllers\Controller;
use App\Support\Blocks\BlockValidator;
use App\Support\Blocks\SiteRenderer;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Page invité de test : rend le document de `tests/Fixtures/blocks/demo-site.json` pour le foyer de `?foyer=` (faute de
 * session foyer, tâche 31). N'existe que dans les tests (voir `DemoSite::register()`), jamais dans `routes/`.
 */
final class DemoProgrammeController extends Controller
{
    public function __invoke(
        Request $request,
        BlockValidator $validator,
        SiteRenderer $renderer,
        DemoHouseholdDirectory $households,
    ): Response {
        $document = $validator->assertValidJson((string) file_get_contents(base_path('tests/Fixtures/blocks/demo-site.json')));
        $foyer = $request->input('foyer');
        $viewer = is_string($foyer) ? $households->viewerFor($foyer) : null;

        $response = Inertia::render('site', ['blocks' => $renderer->render($document, $viewer)])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
