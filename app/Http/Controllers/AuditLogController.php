<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Compliance\Public\Queries\ListAuditLog;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Journal d'audit du mariage (tâche 55d, S8, S12) : lecture seule, réservée aux mariés. La Query refuse (403) tout autre
 * compte par `AuditEventPolicy::viewAny` ; la route est une exemption « membres seulement » explicite du test d'archi,
 * car aucune permission fine n'ouvre cet écran. La réponse est `no-store, private` (`NoStoreResponses`) et l'historique du
 * navigateur est chiffré (les noms de l'équipe et des invités). Pagination par curseur opaque (55c3) : 50 lignes par page,
 * « Précédent » / « Suivant » (le curseur est dans l'URL) ; un curseur illisible est refusé (422), et un curseur d'un autre
 * mariage ne désigne qu'une position dans le journal du mariage du contexte, donc n'ouvre rien.
 */
final class AuditLogController extends Controller
{
    public function index(Request $request, ListAuditLog $log): Response
    {
        Inertia::encryptHistory();

        $cursor = $request->validate(['cursor' => ['nullable', 'string', 'max:200']])['cursor'] ?? null;

        try {
            $page = $log($request->user() ?? abort(401), $cursor);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['cursor' => 'Invalid cursor.']);
        }

        return Inertia::render('wedding/audit-log', [
            'entries' => $page->entries,
            'previousCursor' => $page->previousCursor,
            'nextCursor' => $page->nextCursor,
            'page' => $page->page,
            'pageCount' => $page->pageCount,
        ]);
    }
}
