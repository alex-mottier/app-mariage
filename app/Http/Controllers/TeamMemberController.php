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
 * `team.manage` et `throttle:team-write` ; l'Action `RemoveMember` porte toutes les règles (et relit les droits). Les refus
 * « dernier marié », `not_held` et `own_rights` (droits changés depuis l'affichage, m242) reviennent en erreur de formulaire ; tout autre refus de droits reste un 403.
 */
final class TeamMemberController extends Controller
{
    public function destroy(Request $request, Wedding $wedding, string $membership, RemoveMember $remove): RedirectResponse
    {
        $actor = $request->user() ?? abort(401);

        try {
            $remove($actor, $membership);
        } catch (GrantRefused $refused) {
            // Rights may have changed between the page and the click (m242): these refusals are expected, not a forbidden page.
            $message = match ($refused->rule()) {
                'last_couple' => __('team.last_couple'),
                'not_held', 'own_rights' => __('team.removal_refused'),
                default => null,
            };

            if ($message !== null) {
                throw ValidationException::withMessages(['membership' => $message]);
            }

            throw $refused;
        }

        return to_route('wedding.team', ['wedding' => $wedding], 303);
    }
}
