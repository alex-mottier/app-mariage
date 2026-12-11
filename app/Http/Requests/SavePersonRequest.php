<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Public\Data\PersonInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Création ou modification d'une personne seule (tâche 24d) : nom, type, contact et, à la création seulement, le foyer où la
 * rattacher (`household_id`, absent = foyer créé avec elle) et les groupes (`group_ids`, 24f : lus seulement à la création, identifiants
 * contrôlés par `AddPeopleToGroup` dans le mariage du contexte, 404 sinon ; `plus_one_allowed` (32c2) : booléen (`1`, `0`, `"1"`, `"0"` acceptés, convertis), absent = ne pas toucher ; `new_groups` : noms de groupes créés avec la personne par `CreateGroup`, mêmes règles que sur la fiche). L'accès est refusé avant, par la route (`can:guests.edit`) et par
 * l'Action. Seuls les champs listés sont lus : `wedding_id` ou un champ de santé envoyés par le client sont ignorés. Le foyer
 * est seulement validé comme UUID : l'Action le cherche dans le mariage du contexte et répond 404 s'il n'y est pas (un 422
 * confirmerait qu'un identifiant existe ailleurs, S5).
 */
final class SavePersonRequest extends FormRequest
{
    /** Chiffres, espace, `+`, parenthèses, point, tiret, barre oblique : assez pour « +41 79 123 45 67 », pas pour du texte libre. */
    private const string PHONE_PATTERN = '/^\+?[0-9 ().\/-]{6,32}$/';

    /** Plafond de groupes demandés avec une création : une fiche n'en porte pas davantage en pratique. */
    public const int MAX_GROUPS = 20;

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
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'kind' => ['required', Rule::enum(PersonKind::class)],
            'email' => ['nullable', 'email:rfc', 'max:254'],
            'phone' => ['nullable', 'string', 'regex:'.self::PHONE_PATTERN],
            'household_id' => ['nullable', 'uuid'],
            'group_ids' => ['nullable', 'array', 'max:'.self::MAX_GROUPS],
            'group_ids.*' => ['uuid', 'distinct:ignore_case'],
            'new_groups' => ['nullable', 'array', 'max:'.self::MAX_GROUPS],
            'new_groups.*' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'plus_one_allowed' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'first_name' => 'prénom',
            'last_name' => 'nom',
            'kind' => 'type',
            'email' => 'adresse e-mail',
            'phone' => 'téléphone',
            'household_id' => 'foyer',
            'group_ids' => 'groupes',
            'group_ids.*' => 'groupe',
            'new_groups' => 'nouveaux groupes',
            'new_groups.*' => 'nom du groupe',
            'plus_one_allowed' => '+1',
        ];
    }

    public function toInput(): PersonInput
    {
        /** @var array{first_name: string, last_name?: string|null, kind: string, email?: string|null, phone?: string|null, household_id?: string|null, group_ids?: list<string>|null, new_groups?: list<string>|null, plus_one_allowed?: bool|int|string} $data */
        $data = $this->validated();

        return new PersonInput(
            $data['first_name'],
            $data['last_name'] ?? null,
            $data['kind'] === PersonKind::Child->value ? PersonKind::Child : PersonKind::Adult,
            $data['email'] ?? null,
            $data['phone'] ?? null,
            isset($data['household_id']) ? strtolower($data['household_id']) : null,
            array_map(strtolower(...), $data['group_ids'] ?? []),
            $data['new_groups'] ?? [],
            isset($data['plus_one_allowed']) ? filter_var($data['plus_one_allowed'], FILTER_VALIDATE_BOOLEAN) : null,
        );
    }
}
