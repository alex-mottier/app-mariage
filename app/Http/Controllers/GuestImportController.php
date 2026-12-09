<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Core\Internal\Wedding;
use App\Domains\Guests\Public\Actions\DiscardGuestImport;
use App\Domains\Guests\Public\Actions\StageGuestImport;
use App\Domains\Guests\Public\Actions\StartGuestImport;
use App\Domains\Guests\Public\Exceptions\GuestImportNotReady;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Domains\Guests\Public\Queries\ShowGuestImportPage;
use App\Http\Requests\StageGuestImportRequest;
use App\Http\Requests\StartGuestImportRequest;
use App\Models\User;
use App\Support\Spreadsheet\UnreadableSpreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Import d'invités depuis un tableur ou un copier-coller (tâche 25) : contrôleur mince, les Actions travaillent dans le mariage
 * du contexte (S5). Les routes exigent `guests.edit` (`can`). Étapes : envoyer (`stage`, le fichier est contrôlé avant d'être
 * gardé), choisir les colonnes puis lancer (`start`, le traitement se fait dans un job), suivre le résultat (`show`, l'adresse
 * porte `?import=<id>` ; la page se rafraîchit tant que le job travaille). Un import inconnu ou d'un autre mariage répond 404.
 * Les redirections sont des 303 (jamais de GET qui écrive).
 */
final class GuestImportController extends Controller
{
    public function show(Request $request, Wedding $wedding, ShowGuestImportPage $page): Response
    {
        $import = $request->input('import');

        if ($import !== null && (! is_string($import) || ! Str::isUuid($import))) {
            abort(404);
        }

        return Inertia::render('wedding/guests-import', ['importPage' => $page($import)]);
    }

    public function stage(StageGuestImportRequest $request, Wedding $wedding, StageGuestImport $stage): RedirectResponse
    {
        $user = $request->user() instanceof User ? $request->user() : abort(401);

        try {
            $id = $stage($user, $request->content());
        } catch (UnreadableSpreadsheet $refused) {
            throw ValidationException::withMessages([$request->source() => __('guests.import.refused.'.$refused->reason)]);
        }

        return $this->toImport($wedding, $id);
    }

    public function start(StartGuestImportRequest $request, Wedding $wedding, string $import, StartGuestImport $start): RedirectResponse
    {
        try {
            $start($import, $request->toMapping(), $request->firstRowIsHeader());
        } catch (GuestLimitReached) {
            throw ValidationException::withMessages(['mapping' => __('guests.limit_reached', ['max' => (string) CountRemainingGuestSlots::maxPeople()])]);
        } catch (GuestImportNotReady $notReady) {
            if ($notReady->mappingProblem) {
                throw ValidationException::withMessages(['mapping' => __('guests.import.invalid_mapping')]);
            }

            abort(409);
        }

        return $this->toImport($wedding, $import);
    }

    public function destroy(Wedding $wedding, string $import, DiscardGuestImport $discard): RedirectResponse
    {
        try {
            $discard($import);
        } catch (GuestImportNotReady) {
            abort(409);
        }

        return to_route('wedding.guests.import', ['wedding' => $wedding], 303);
    }

    private function toImport(Wedding $wedding, string $import): RedirectResponse
    {
        return to_route('wedding.guests.import', ['wedding' => $wedding, 'import' => $import], 303);
    }
}
