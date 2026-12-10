<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\HouseholdGuard;
use App\Domains\Guests\Public\Actions\SubmitRsvp;
use App\Domains\Guests\Public\Data\RsvpRefusal;
use App\Domains\Guests\Public\Exceptions\RsvpRefused;
use App\Http\Requests\SubmitRsvpRequest;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Envoi des réponses d'un foyer (tâche 32a, S3, S5, S12, m102) : POST `/repondre`. Le foyer est celui de la session invité
 * (`HouseholdGuard`), jamais un champ de la requête. Sans session de foyer : 403, rien n'est écrit. Réponse refusée par les règles
 * du serveur : 422 avec l'erreur `answers` (`closed` : date limite passée ; `refused` : tout le reste, sans détail). Succès : 303
 * vers l'accueil du site du mariage ; l'écran de la tâche 32b choisira sa propre destination. Les props de lecture sont celles de
 * `ShowHouseholdRsvp`.
 */
final readonly class GuestRsvpController
{
    public function __construct(private WeddingContext $context, private HouseholdGuard $guard, private SubmitRsvp $submit) {}

    public function submit(SubmitRsvpRequest $request): RedirectResponse
    {
        $householdId = $this->guard->id();

        abort_if($householdId === null, 403);

        try {
            ($this->submit)($householdId, $request->answers());
        } catch (RsvpRefused $refused) {
            throw ValidationException::withMessages(['answers' => $refused->reason === RsvpRefusal::Closed ? 'closed' : 'refused']);
        }

        return redirect()->route('guest.home', ['slug' => $this->context->wedding()->slug], 303);
    }
}
