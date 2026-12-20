<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Home\Public\Queries\GetWeddingHome;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Accueil d'un mariage (tâche 18f) : contrôleur mince, la Query lit le mariage du contexte (`wedding.context`) et
 * renvoie un DTO ; aucune écriture, aucune donnée d'un autre mariage.
 */
final class WeddingHomeController extends Controller
{
    public function __invoke(GetWeddingHome $home): Response
    {
        return Inertia::render('wedding/home', ['home' => $home(Gate::allows('team.manage'))]);
    }
}
