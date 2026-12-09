<?php

declare(strict_types=1);

namespace App\Http\Requests;

/**
 * Création d'un groupe à la volée avec la sélection à y mettre (tâche 26) : le nom en plus de `GroupPeopleRequest`.
 * Le nom est nettoyé et sa casse comparée par l'Action `CreateGroup`.
 */
final class NewGroupRequest extends GroupPeopleRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:80'], ...parent::rules()];
    }

    public function groupName(): string
    {
        return $this->string('name')->toString();
    }
}
