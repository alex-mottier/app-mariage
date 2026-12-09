<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Création de plusieurs événements à partir de leur nom (l'état vide de l'écran Événements, tâche 27a). Heure et lieu viennent
 * ensuite, dans le panneau de chaque événement.
 */
final class NewEventsRequest extends FormRequest
{
    public const int MAX_AT_ONCE = 10;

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
            'names' => ['required', 'array', 'min:1', 'max:'.self::MAX_AT_ONCE],
            'names.*' => ['required', 'string', 'max:120', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['names' => 'événements', 'names.*' => 'nom'];
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        /** @var array{names: array<int, string>} $data */
        $data = $this->validated();

        return array_values(array_map(trim(...), $data['names']));
    }
}
