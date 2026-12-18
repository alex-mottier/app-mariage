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
use Inertia\Inertia;
use Inertia\Response;

/**
 * Création d'un mariage depuis la console (22b2a, S5, S11). Toujours par `CreateWeddingAsPlatformAdmin` avec le compte du
 * garde `admin`, jamais par `CreateWedding` seule : pas de mariage sans trace. Un refus de fond revient en erreur de validation, posée sous le champ fautif (m296) ; en cas de succès, retour à la liste
 * avec un message.
 */
final readonly class CreateWeddingController
{
    public function __construct(private CreateWeddingAsPlatformAdmin $create) {}

    public function create(): Response
    {
        return Inertia::render('weddings-new');
    }

    public function __invoke(CreateWeddingRequest $request): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        assert($admin instanceof User);

        try {
            ($this->create)($admin, $request->weddingInput(), $request);
        } catch (InvalidWeddingInput $e) {
            $date = $e->field === 'wedding_date';
            $field = in_array($e->field, ['partner_one', 'partner_two', 'wedding_date'], true) ? $e->field : 'partner_one';

            throw ValidationException::withMessages([$field => __($date ? 'console.wedding.invalid_date' : 'console.wedding.invalid_name')]);
        } catch (InvalidWeddingSlug) {
            throw ValidationException::withMessages(['slug' => __('console.wedding.invalid_slug')]);
        } catch (WeddingSlugTaken) {
            throw ValidationException::withMessages(['slug' => __('console.wedding.slug_taken')]);
        }

        Inertia::flash('status', __('console.wedding.created'));

        return redirect()->route('admin.weddings');
    }
}
