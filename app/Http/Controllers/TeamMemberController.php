<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Actions\RemoveMember;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Core\Internal\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Retrait d'un membre de l'équipe (tâche 55b2b, S9) : contrôleur mince, à part de la lecture pour que `TeamWriteRoutesTest`
 * (qui cherche les routes par l'action qu'elles appellent) ne confonde pas la liste avec une écriture. La route exige
 * `team.manage` et `throttle:team-write` ; l'Action `RemoveMember` porte toutes les règles (et relit les droits). Le refus
 * « dernier marié » revient en erreur de formulaire ; tout autre refus de droits reste un 403.
 */
final class TeamMemberController extends Controller
{
    public function destroy(Request $request, Wedding $wedding, string $membership, RemoveMember $remove): RedirectResponse
    {
        $actor = $request->user() ?? abort(401);

        try {
            $remove($actor, $membership);
        } catch (GrantRefused $refused) {
            if ($refused->rule() === 'last_couple') {
                throw ValidationException::withMessages(['membership' => __('team.last_couple')]);
            }

            throw $refused;
        }

        return to_route('wedding.team', ['wedding' => $wedding], 303);
    }
}
