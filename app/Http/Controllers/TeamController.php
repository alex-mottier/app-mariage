<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Queries\ListTeamMembers;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Équipe du mariage (tâche 55b2b, S8, S9) : contrôleur mince. La lecture exige `team.manage` (`can`, sur la route) ;
 * la Query renvoie un DTO sans préférence personnelle. Le retrait est dans `TeamMemberController`.
 */
final class TeamController extends Controller
{
    public function index(ListTeamMembers $team): Response
    {
        return Inertia::render('wedding/team', ['team' => $team()]);
    }
}
