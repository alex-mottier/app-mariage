<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Data\HouseholdMemberInput;
use App\Support\Tenancy\WeddingRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Création ou modification d'un foyer (tâche 24b) : nom, contact et liste complète des membres. L'accès est refusé avant, par
 * la route (`can:guests.edit`). Seuls les champs listés sont lus : `wedding_id`, `household_id` ou un champ de santé envoyés
 * par le client sont ignorés. L'identifiant d'un membre est cherché dans le mariage du contexte (`WeddingRule`) ; l'Action
 * vérifie en plus qu'il appartient bien à ce foyer. `seen_ids` (présent à la modification, vide permis) liste les membres affichés
 * par le formulaire. `members.*.group_ids` (24f) : groupes d'un membre créé, contrôlés par `AddPeopleToGroup` (404 si inconnu
 * ou d'un autre mariage) ; ignorés pour un membre existant ; `members.*.plus_one_allowed` (32c2) : booléen, absent = ne pas toucher ; `members.*.new_groups` : noms de groupes à créer (24f), même règle. Pas de règle `distinct` : elle comparerait les groupes de tous les membres entre eux (deux personnes dans le même groupe sont permises) ; `GroupsOnCreate` retire les doublons de chaque personne. `seen_ids` liste les membres affichés par le formulaire : l'Action refuse de retirer quelqu'un d'autre (m160).
 */
final class SaveHouseholdRequest extends FormRequest
{
    public const int ADDRESS_MAX = 300;

    /** Chiffres, espace, `+`, parenthèses, point, tiret, barre oblique : assez pour « +41 79 123 45 67 », pas pour du texte libre. */
    private const string PHONE_PATTERN = '/^\+?[0-9 ().\/-]{6,32}$/';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxMembers = config('guests.max_household_members');

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email:rfc', 'max:254'],
            'phone' => ['nullable', 'string', 'regex:'.self::PHONE_PATTERN],
            'address' => ['nullable', 'string', 'max:'.self::ADDRESS_MAX],
            'members' => ['required', 'array', 'min:1', 'max:'.(is_int($maxMembers) ? $maxMembers : 20)],
            'seen_ids' => [$this->isMethod('PUT') ? 'present' : 'nullable', 'array', 'max:'.(is_int($maxMembers) ? $maxMembers : 20)],
            'seen_ids.*' => ['uuid'],
            'members.*' => ['array'],
            'members.*.id' => ['nullable', 'uuid', 'distinct', WeddingRule::exists(Person::class)],
            'members.*.first_name' => ['required', 'string', 'max:100'],
            'members.*.last_name' => ['nullable', 'string', 'max:100'],
            'members.*.kind' => ['required', Rule::enum(PersonKind::class)],
            'members.*.email' => ['nullable', 'email:rfc', 'max:254'],
            'members.*.phone' => ['nullable', 'string', 'regex:'.self::PHONE_PATTERN],
            'members.*.group_ids' => ['nullable', 'array', 'max:'.SavePersonRequest::MAX_GROUPS],
            'members.*.group_ids.*' => ['uuid'],
            'members.*.new_groups' => ['nullable', 'array', 'max:'.SavePersonRequest::MAX_GROUPS],
            'members.*.new_groups.*' => ['required', 'string', 'max:80'],
            'members.*.plus_one_allowed' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nom du foyer',
            'email' => 'adresse e-mail',
            'phone' => 'téléphone',
            'address' => 'adresse',
            'members' => 'membres',
            'members.*.id' => 'membre',
            'members.*.first_name' => 'prénom',
            'members.*.last_name' => 'nom',
            'members.*.kind' => 'type',
            'members.*.email' => 'adresse e-mail',
            'members.*.phone' => 'téléphone',
            'members.*.group_ids' => 'groupes',
            'members.*.group_ids.*' => 'groupe',
            'members.*.new_groups' => 'nouveaux groupes',
            'members.*.new_groups.*' => 'nom du groupe',
            'members.*.plus_one_allowed' => '+1',
        ];
    }

    public function toInput(): HouseholdInput
    {
        /** @var array{name: string, email?: string|null, phone?: string|null, address?: string|null, seen_ids?: list<string>|null, members: array<int, array{id?: string|null, first_name: string, last_name?: string|null, kind: string, email?: string|null, phone?: string|null, group_ids?: list<string>|null, new_groups?: list<string>|null, plus_one_allowed?: bool|int|string}>} $data */
        $data = $this->validated();

        return new HouseholdInput(
            $data['name'],
            $data['email'] ?? null,
            $data['phone'] ?? null,
            array_map(fn (array $member): HouseholdMemberInput => new HouseholdMemberInput(
                $member['id'] ?? null,
                $member['first_name'],
                $member['last_name'] ?? null,
                $member['kind'] === PersonKind::Child->value ? PersonKind::Child : PersonKind::Adult,
                $member['email'] ?? null,
                $member['phone'] ?? null,
                array_map(strtolower(...), $member['group_ids'] ?? []),
                $member['new_groups'] ?? [],
                isset($member['plus_one_allowed']) ? filter_var($member['plus_one_allowed'], FILTER_VALIDATE_BOOLEAN) : null,
            ), array_values($data['members'])),
            $data['seen_ids'] ?? null,
            $data['address'] ?? null,
        );
    }
}
