<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domains\Guests\Public\Data\RsvpAnswerInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Envoi des réponses d'un foyer (tâche 32a) : `answers`, une liste de `{personId, eventId, attending}`. Rien d'autre n'est lu : pas
 * d'identifiant de foyer (il vient de la session, m102, S3), pas de champ libre (S12). Les règles d'invitation sont celles de l'Action,
 * relues côté serveur ; ici seulement la forme.
 */
final class SubmitRsvpRequest extends FormRequest
{
    public const int MAX_ANSWERS = 200;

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
            'answers' => ['required', 'array', 'min:1', 'max:'.self::MAX_ANSWERS],
            'answers.*.personId' => ['required', 'uuid'],
            'answers.*.eventId' => ['required', 'uuid'],
            'answers.*.attending' => ['required', 'boolean'],
        ];
    }

    /**
     * @return list<RsvpAnswerInput>
     */
    public function answers(): array
    {
        $answers = [];

        foreach (array_keys((array) $this->validated('answers')) as $index) {
            $answers[] = new RsvpAnswerInput(
                strtolower($this->string("answers.{$index}.personId")->toString()),
                strtolower($this->string("answers.{$index}.eventId")->toString()),
                $this->boolean("answers.{$index}.attending"),
            );
        }

        return $answers;
    }
}
