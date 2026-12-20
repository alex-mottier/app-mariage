<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Queries\ListPendingAccessLinks;
use App\Domains\Access\Public\Queries\ListTeamMembers;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Équipe du mariage (tâche 55b2b, S8, S9) : contrôleur mince. La lecture exige `team.manage` (`can`, sur la route) ;
 * les Queries renvoient des DTO sans préférence personnelle, ni jeton (55c2a : liens en attente, bornés). Le retrait est dans `TeamMemberController`.
 */
final class TeamController extends Controller
{
    public function index(Request $request, ListTeamMembers $team, ListPendingAccessLinks $pending): Response
    {
        // m201 : l'historique du navigateur chiffre les e-mails de l'équipe (poste partagé, membre retiré, bouton Retour).
        Inertia::encryptHistory();

        return Inertia::render('wedding/team', [
            'team' => $team($request->user() ?? abort(401)),
            'invitations' => $pending(),
        ]);
    }
}
