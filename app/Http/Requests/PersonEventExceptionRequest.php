<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Exception d'une personne pour un événement (tâche 27c) : `invited` (vrai : invitée en plus, faux : pas invitée) et, pour
 * revenir au panneau du foyer après l'écriture, `household` (identifiant du foyer, utilisé seulement pour la redirection :
 * l'Action ne le lit pas). L'accès est refusé avant, par la route (`can:events.manage`) ; la personne et l'événement viennent
 * de l'URL et sont relus par l'Action dans le mariage du contexte.
 */
final class PersonEventExceptionRequest extends FormRequest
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
            'invited' => ['required', 'boolean'],
            'household' => ['nullable', 'uuid'],
            'person_panel' => ['nullable', 'boolean'],
        ];
    }

    public function invited(): bool
    {
        return $this->boolean('invited');
    }

    /** Vrai quand l'écriture vient de la fiche de la personne (tâche 24d) : le retour rouvre cette fiche, pas celle du foyer. */
    public function fromPersonPanel(): bool
    {
        return $this->boolean('person_panel');
    }

    public function household(): ?string
    {
        return $this->filled('household') ? strtolower($this->string('household')->toString()) : null;
    }
}
