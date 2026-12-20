<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Actions\RecordExpiredAccessLinks;
use App\Domains\Access\Public\Queries\ListPendingAccessLinks;
use App\Domains\Access\Public\Queries\ListTeamMembers;
use App\Domains\Core\Internal\Wedding;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Équipe du mariage (tâche 55b2b, S8, S9) : contrôleur mince. La lecture exige `team.manage` (`can`, sur la route) ;
 * `RecordExpiredAccessLinks` inscrit les expirations (m347) ; les Queries renvoient des DTO sans préférence personnelle, ni jeton (55c2a : liens en attente, bornés). Le retrait est dans `TeamMemberController`.
 */
final class TeamController extends Controller
{
    public function index(Request $request, Wedding $wedding, ListTeamMembers $team, ListPendingAccessLinks $pending, RecordExpiredAccessLinks $recordExpired): Response
    {
        // m347 : un lien expiré arrive au journal à l'ouverture de l'écran, sans attendre une nouvelle tentative (une seule fois par lien).
        $recordExpired($wedding);

        // m201 : l'historique du navigateur chiffre les e-mails de l'équipe (poste partagé, membre retiré, bouton Retour).
        Inertia::encryptHistory();

        return Inertia::render('wedding/team', [
            'team' => $team($request->user() ?? abort(401)),
            'invitations' => $pending(),
        ]);
    }
}
