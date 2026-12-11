<?php

declare(strict_types=1);

namespace Tests\Support\Blocks;

use App\Auth\GuestViewerResolver;
use App\Http\Controllers\Controller;
use App\Support\Blocks\SiteRenderer;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/**
 * Page invité de test : rend le document lié dans le conteneur (`tests.site-document`) pour le foyer de la SESSION (garde
 * `guest`), comme le fera le site réel. N'existe que dans les tests (`DemoSite::registerSession()`).
 */
final class SessionSiteController extends Controller
{
    public function __invoke(Request $request, SiteRenderer $renderer, GuestViewerResolver $viewer): Response
    {
        /** @var stdClass $document */
        $document = app('tests.site-document');

        return Inertia::render('site', ['blocks' => $renderer->render($document, $viewer())]);
    }
}
