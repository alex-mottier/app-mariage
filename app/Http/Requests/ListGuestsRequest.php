<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domains\Guests\Public\Data\GuestListView;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtres de la liste des invités (tâche 24a) : vue, foyer, groupe. L'accès est refusé avant, par la route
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
        ];
    }

    public function view(): GuestListView
    {
        return GuestListView::tryFrom($this->string('view')->toString()) ?? GuestListView::People;
    }

    public function household(): ?string
    {
        return $this->filled('household') ? $this->string('household')->toString() : null;
    }

    public function group(): ?string
    {
        return $this->filled('group') ? $this->string('group')->toString() : null;
    }
}
