<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Actions\PinWedding;
use App\Domains\Access\Public\Actions\UnpinWedding;
use App\Domains\Core\Internal\Wedding;
use App\Http\Requests\WeddingPinRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Épingler et désépingler un mariage pour le compte connecté (tâche 18e) : POST seulement, dans le groupe d'un mariage.
 * Le contrôleur ne fait que déléguer aux Actions avec **son** compte.
 */
final class WeddingPinController extends Controller
{
    public function store(WeddingPinRequest $request, Wedding $wedding, PinWedding $pin): RedirectResponse
    {
        $pin($wedding, $request->user() instanceof User ? $request->user() : abort(401));

        return back();
    }

    public function destroy(WeddingPinRequest $request, Wedding $wedding, UnpinWedding $unpin): RedirectResponse
    {
        $unpin($wedding, $request->user() instanceof User ? $request->user() : abort(401));

        return back();
    }
}
