<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domains\Access\Public\Actions\CreateWeddingAsPlatformAdmin;
use App\Domains\Core\Public\Exceptions\InvalidWeddingInput;
use App\Domains\Core\Public\Exceptions\InvalidWeddingSlug;
use App\Domains\Core\Public\Exceptions\WeddingSlugTaken;
use App\Http\Requests\Admin\CreateWeddingRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Création d'un mariage depuis la console (22b2a, S5, S11). Toujours par `CreateWeddingAsPlatformAdmin` avec le compte du
 * garde `admin`, jamais par `CreateWedding` seule : pas de mariage sans trace. Un refus de fond revient en erreur de validation.
 */
final readonly class CreateWeddingController
{
    public function __construct(private CreateWeddingAsPlatformAdmin $create) {}

    public function __invoke(CreateWeddingRequest $request): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        assert($admin instanceof User);

        try {
            ($this->create)($admin, $request->weddingInput(), $request);
        } catch (InvalidWeddingInput) {
            throw ValidationException::withMessages(['partner_one' => 'Les prénoms ne sont pas valides (une ligne, au moins une lettre, 60 caractères au plus).']);
        } catch (InvalidWeddingSlug) {
            throw ValidationException::withMessages(['slug' => 'Cette adresse de site n\'est pas valide ou est réservée.']);
        } catch (WeddingSlugTaken) {
            throw ValidationException::withMessages(['slug' => 'Cette adresse de site est déjà prise.']);
        }

        return redirect()->route('admin.home');
    }
}
