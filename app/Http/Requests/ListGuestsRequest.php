<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domains\Guests\Public\Data\GuestListView;
use App\Domains\Guests\Public\Data\GuestResponseStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtres de la liste des invités (tâche 24a) : vue, foyer, groupe, réponse (tâche 35b) ; panneau ouvert (`?panel=household:<id>`, tâche 24b). L'accès est refusé avant, par la route
 * (`can:guests.view`). Un identifiant d'un autre mariage est valide mais ne trouve rien (le scope de la Query) : la
 * réponse est la même que pour un identifiant inconnu, aucun oracle d'existence (S5).
 */
final class ListGuestsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'view' => ['nullable', Rule::enum(GuestListView::class)],
            'household' => ['nullable', 'uuid'],
            'group' => ['nullable', 'uuid'],
            'response' => ['nullable', Rule::enum(GuestResponseStatus::class)->only([GuestResponseStatus::Answered, GuestResponseStatus::Pending])],
            'panel' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function view(): GuestListView
    {
        return GuestListView::tryFrom($this->string('view')->toString()) ?? GuestListView::People;
    }

    /** Le filtre de réponse (tâche 35b) : répondu ou en attente ; toute autre valeur est refusée par la validation. */
    public function response(): ?GuestResponseStatus
    {
        return $this->filled('response') ? GuestResponseStatus::tryFrom($this->string('response')->toString()) : null;
    }

    public function household(): ?string
    {
        return $this->filled('household') ? $this->string('household')->toString() : null;
    }

    public function group(): ?string
    {
        return $this->filled('group') ? $this->string('group')->toString() : null;
    }

    /**
     * Le foyer que `?panel=household:<id>` ouvre : l'identifiant brut (la Query le valide et le cherche dans le mariage ;
     * un format invalide ne trouve rien, 404). `null` si le panneau n'est pas celui d'un foyer existant (`?panel=household`
     * seul = nouveau foyer, sans donnée à lire).
     */
    public function panelHouseholdId(): ?string
    {
        $panel = $this->string('panel')->toString();

        return str_starts_with($panel, 'household:') ? substr($panel, strlen('household:')) : null;
    }

    /**
     * La personne que `?panel=person:<id>` ouvre (tâche 24d) : l'identifiant brut, que la Query valide et cherche dans le
     * mariage (un format invalide ou inconnu ne trouve rien, 404). `?panel=person` seul = nouvelle personne, sans donnée à lire.
     */
    public function panelPersonId(): ?string
    {
        $panel = $this->string('panel')->toString();

        return str_starts_with($panel, 'person:') ? substr($panel, strlen('person:')) : null;
    }
}
