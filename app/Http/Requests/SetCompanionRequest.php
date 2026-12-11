<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domains\Guests\Public\Actions\SetCompanion;
use App\Domains\Guests\Public\Data\CompanionInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Accompagnant (+1) saisi sur l'écran « Répondre » (32d) : la personne qui l'amène, « vient-il ? » et son prénom (obligatoire s'il
 * vient) et son nom (facultatif). Texte brut seulement, borné ; jamais d'identifiant de foyer ni de lien (ils viennent de la
 * session, S3). Les règles d'accord, de place et de date limite sont celles de l'Action, relues côté serveur.
 */
final class SetCompanionRequest extends FormRequest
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
            'personId' => ['required', 'uuid'],
            'coming' => ['required', 'boolean'],
            'firstName' => ['exclude_unless:coming,true,1', 'required', 'string', 'max:'.SetCompanion::MAX_NAME],
            'lastName' => ['exclude_unless:coming,true,1', 'nullable', 'string', 'max:'.SetCompanion::MAX_NAME],
        ];
    }

    public function personId(): string
    {
        return strtolower($this->string('personId')->toString());
    }

    public function companion(): ?CompanionInput
    {
        if (! $this->boolean('coming')) {
            return null;
        }

        $last = $this->input('lastName');

        return new CompanionInput($this->string('firstName')->toString(), is_string($last) ? $last : null);
    }
}
