<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Actions\InviteCoOrganizer;
use App\Domains\Access\Public\MembershipPreset;
use DateInterval;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;

/**
 * Invitation d'un co-organisateur (tâche 55c2a, S1, S9) : contrôleur mince. La route exige `team.manage` et `throttle:team-write` ;
 * `InviteCoOrganizer` vérifie encore les droits sous verrou et refuse (403) tout ce que l'invitant ne détient pas. Le lien n'existe
 * que dans cette réponse JSON `no-store, private` (`NoStoreResponses`), comme celui de la console (22c3) : jamais en message de
 * session, jamais dans les props ni une redirection.
 */
final class TeamInvitationController extends Controller
{
    public const string VALIDITY = 'P7D';

    public function store(Request $request, InviteCoOrganizer $invite): JsonResponse
    {
        $data = $request->validate(['budget' => ['sometimes', 'boolean']]);
        $preset = ($data['budget'] ?? false) ? MembershipPreset::CoOrganizerWithBudget : MembershipPreset::CoOrganizer;

        $issued = $invite($request->user() ?? abort(401), $preset, new DateInterval(self::VALIDITY));

        return response()->json([
            'url' => route('access-link.show', ['token' => $issued->token]),
            'expiresAt' => Date::instance($issued->expiresAt)->utc()->toIso8601String(),
        ]);
    }
}
