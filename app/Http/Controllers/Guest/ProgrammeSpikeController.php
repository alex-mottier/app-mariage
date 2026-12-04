<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\Support\Blocks\BlockValidator;
use App\Support\Blocks\SiteRenderer;
use App\Support\Blocks\Spike\SpikeHouseholdDirectory;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * JETABLE (spike tâche 17, ADR 005) : page invité du bloc « Programme », réservée à `local` et `testing` (404 ailleurs,
 * même si la route est en cache). Le foyer vient de `?foyer=` faute de session foyer (tâche 31) : c'est précisément
 * pourquoi la page n'existe pas en production. Le document est une fixture (tâche 36 : colonne JSONB du mariage).
 */
final class ProgrammeSpikeController extends Controller
{
    public function __invoke(
        Request $request,
        BlockValidator $validator,
        SiteRenderer $renderer,
        SpikeHouseholdDirectory $households,
    ): Response {
        abort_unless(app()->environment(['local', 'testing']), 404);

        $document = $validator->assertValidJson((string) file_get_contents(resource_path('blocks/fixtures/demo-site.json')));
        $foyer = $request->input('foyer');
        $viewer = is_string($foyer) ? $households->viewerFor($foyer) : null;

        $response = Inertia::render('site', ['blocks' => $renderer->render($document, $viewer)])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
