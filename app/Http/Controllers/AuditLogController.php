<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Compliance\Public\Queries\ListAuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Journal d'audit du mariage (tâche 55d, S8, S12) : lecture seule, réservée aux mariés. La Query refuse (403) tout autre
 * compte par `AuditEventPolicy::viewAny` ; la route est une exemption « membres seulement » explicite du test d'archi,
 * car aucune permission fine n'ouvre cet écran. La réponse est `no-store, private` (`NoStoreResponses`) et l'historique du
 * navigateur est chiffré (les noms de l'équipe et des invités).
 */
final class AuditLogController extends Controller
{
    public function index(Request $request, ListAuditLog $log): Response
    {
        Inertia::encryptHistory();

        return Inertia::render('wedding/audit-log', ['entries' => $log($request->user() ?? abort(401))]);
    }
}
