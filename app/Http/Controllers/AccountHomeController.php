<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Queries\ListUserWeddings;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Où un compte arrive (tâche 18e) : après la connexion (`/dashboard`, `config/fortify.php` `home`), depuis « Ouvrir mon
 * espace » et sur « Mes mariages ». Un seul mariage : directement son back-office, jamais la page de choix ; plusieurs :
 * « Mes mariages » ; aucun : un état vide utile. La liste vient de `ListUserWeddings` (les mariages du compte).
 */
final class AccountHomeController extends Controller
{
    public function dashboard(Request $request, ListUserWeddings $list): RedirectResponse|Response
    {
        return $this->redirectFor($request, $list) ?? Inertia::render('dashboard');
    }

    public function weddings(Request $request, ListUserWeddings $list): RedirectResponse|Response
    {
        $user = $request->user();
        $weddings = $user instanceof User ? $list($user) : [];

        return count($weddings) === 1
            ? to_route('wedding.home', ['wedding' => $weddings[0]->slug])
            : Inertia::render('weddings/index');
    }

    private function redirectFor(Request $request, ListUserWeddings $list): ?RedirectResponse
    {
        $user = $request->user();
        $weddings = $user instanceof User ? $list($user) : [];

        return match (count($weddings)) {
            0 => null,
            1 => to_route('wedding.home', ['wedding' => $weddings[0]->slug]),
            default => to_route('weddings.index'),
        };
    }
}
