<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domains\Guests\Public\Data\CompanionChange;
use App\Domains\Guests\Public\Data\CompanionInput;
use App\Domains\Guests\Public\Data\HealthChange;
use App\Domains\Guests\Public\Data\RsvpAnswerInput;
use App\Domains\Guests\Public\Exceptions\PersonHealthRefused;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Envoi des réponses d'un foyer (tâche 32a) : `answers`, une liste de `{personId, eventId, attending}`. 32d : `companions`, une
 * liste facultative de `{personId, coming, firstName, lastName}` (la personne qui amène le +1, « vient-il ? », prénom obligatoire s'il vient,
 * nom facultatif ; texte brut borné, le serveur relit tout). Rien d'autre n'est lu : pas
 * d'identifiant de foyer (il vient de la session, m102, S3), pas de champ libre (S12). Les règles d'invitation sont celles de l'Action,
 * relues côté serveur ; ici seulement la forme. 34b2 (S12) : `health`, une liste facultative de `{personId, allergies, consent, consentTextId,
 * onBehalfConsent, onBehalfTextId}` (`allergies` toujours présent : vide ou nul = effacer ; sans `answers`, une correction ou un effacement
 * seul). Aucun `enteredBy` ni identifiant de foyer n'est lu (m387) : le serveur les déduit de la session. Ces champs ne sont jamais remis en
 * session après une erreur (`ForbiddenFields`).
 */
final class SubmitRsvpRequest extends FormRequest
{
    public const int MAX_ANSWERS = 200;

    public const int MAX_COMPANIONS = 50;

    public const int MAX_HEALTH = 50;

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
            'answers' => ['required_without:health', 'array', 'min:1', 'max:'.self::MAX_ANSWERS],
            'answers.*.personId' => ['required', 'uuid'],
            'answers.*.eventId' => ['required', 'uuid'],
            'answers.*.attending' => ['required', 'boolean'],
            'health' => ['sometimes', 'array', 'max:'.self::MAX_HEALTH],
            'health.*.personId' => ['required', 'uuid'],
            'health.*.allergies' => ['present', 'nullable', 'string', 'max:'.PersonHealthRefused::MAX_LENGTH],
            'health.*.consent' => ['sometimes', 'boolean'],
            'health.*.consentTextId' => ['nullable', 'uuid'],
            'health.*.onBehalfConsent' => ['sometimes', 'boolean'],
            'health.*.onBehalfTextId' => ['nullable', 'uuid'],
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

    /**
     * @return list<HealthChange>
     */
    public function health(): array
    {
        $changes = [];

        foreach (array_keys((array) $this->validated('health', [])) as $index) {
            $allergies = $this->input("health.{$index}.allergies");
            $text = $this->input("health.{$index}.consentTextId");
            $onBehalfText = $this->input("health.{$index}.onBehalfTextId");

            $changes[] = new HealthChange(
                strtolower($this->string("health.{$index}.personId")->toString()),
                is_string($allergies) ? $allergies : null,
                $this->boolean("health.{$index}.consent"),
                is_string($text) ? strtolower($text) : null,
                $this->boolean("health.{$index}.onBehalfConsent"),
                is_string($onBehalfText) ? strtolower($onBehalfText) : null,
            );
        }

        return $changes;
    }
}
