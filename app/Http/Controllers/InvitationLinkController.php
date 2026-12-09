<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Actions\CopyInvitationLink;
use App\Domains\Access\Public\Actions\IssueInvitationLink;
use App\Domains\Access\Public\Actions\RegenerateInvitationLink;
use App\Domains\Access\Public\Actions\RevokeInvitationLink;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Lien d'invitation d'un foyer (tâche 28a, S2, S5) : créer, remplacer, révoquer, et lire le lien pour le copier. Les routes
 * exigent `guests.edit` et la limite d'écriture `guests-write` ; le contrôleur délègue aux Actions, qui cherchent le foyer
 * dans le mariage du contexte (inconnu ou d'un autre mariage : 404). Le lien n'est jamais dans les props d'une page : il ne
 * sort que dans la réponse JSON du POST `reveal` (`no-store, private`, `NoStoreResponses`), jamais dans une redirection, la
 * session ou un journal.
 */
final class InvitationLinkController extends Controller
{
    public function store(Request $request, Wedding $wedding, string $household, IssueInvitationLink $issue): RedirectResponse
    {
        $issue($this->actor($request), $household);

        return $this->toPanel($wedding, $household);
    }

    public function regenerate(Request $request, Wedding $wedding, string $household, RegenerateInvitationLink $regenerate): RedirectResponse
    {
        $regenerate($this->actor($request), $household);

        return $this->toPanel($wedding, $household);
    }

    public function destroy(Request $request, Wedding $wedding, string $household, RevokeInvitationLink $revoke): RedirectResponse
    {
        $revoke($this->actor($request), $household);

        return $this->toPanel($wedding, $household);
    }

    public function reveal(Request $request, Wedding $wedding, string $household, CopyInvitationLink $copy): JsonResponse
    {
        return response()->json(['url' => $copy($this->actor($request), $household) ?? abort(404)]);
    }

    private function actor(Request $request): User
    {
        return $request->user() instanceof User ? $request->user() : abort(401);
    }

    private function toPanel(Wedding $wedding, string $householdId): RedirectResponse
    {
        return to_route('wedding.guests', ['wedding' => $wedding, 'panel' => 'household:'.$householdId], 303);
    }
}
