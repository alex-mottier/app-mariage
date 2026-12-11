<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domains\Guests\Public\Data\CompanionChange;
use App\Domains\Guests\Public\Data\CompanionInput;
use App\Domains\Guests\Public\Data\RsvpAnswerInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Envoi des réponses d'un foyer (tâche 32a) : `answers`, une liste de `{personId, eventId, attending}`. 32d : `companions`, une
 * liste facultative de `{personId, coming, firstName, lastName}` (la personne qui amène le +1, « vient-il ? », prénom obligatoire s'il vient,
 * nom facultatif ; texte brut borné, le serveur relit tout). Rien d'autre n'est lu : pas
 * d'identifiant de foyer (il vient de la session, m102, S3), pas de champ libre (S12). Les règles d'invitation sont celles de l'Action,
 * relues côté serveur ; ici seulement la forme.
 */
final class SubmitRsvpRequest extends FormRequest
{
    public const int MAX_ANSWERS = 200;

    public const int MAX_COMPANIONS = 50;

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
            'companions' => ['sometimes', 'array', 'max:'.self::MAX_COMPANIONS],
            'companions.*.personId' => ['required', 'uuid'],
            'companions.*.coming' => ['required', 'boolean'],
            'companions.*.firstName' => ['exclude_unless:companions.*.coming,true,1', 'required', 'string', 'max:'.CompanionInput::MAX_NAME],
            'companions.*.lastName' => ['exclude_unless:companions.*.coming,true,1', 'nullable', 'string', 'max:'.CompanionInput::MAX_NAME],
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

    /**
     * @return list<CompanionChange>
     */
    public function companions(): array
    {
        $changes = [];

        foreach (array_keys((array) $this->validated('companions', [])) as $index) {
            $last = $this->input("companions.{$index}.lastName");
            $coming = $this->boolean("companions.{$index}.coming");

            $changes[] = new CompanionChange(
                strtolower($this->string("companions.{$index}.personId")->toString()),
                $coming ? new CompanionInput($this->string("companions.{$index}.firstName")->toString(), is_string($last) ? $last : null) : null,
            );
        }

        return $changes;
    }
}
