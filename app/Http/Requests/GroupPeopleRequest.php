<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domains\Access\Public\Actions\AddPeopleToGroup;
use App\Domains\Core\Internal\Person;
use App\Support\Tenancy\WeddingRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Sélection de personnes à ajouter à un groupe (tâche 26). L'accès est refusé avant, par la route (`can:guests.edit`).
 * Chaque identifiant est cherché dans le mariage du contexte (`WeddingRule`) ; la sélection est bornée. Seul
 * `person_ids` est lu : `wedding_id` ou un grant envoyés par le client sont ignorés.
 */
class GroupPeopleRequest extends FormRequest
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
            'person_ids' => ['required', 'array', 'min:1', 'max:'.AddPeopleToGroup::MAX_PEOPLE],
            'person_ids.*' => ['required', 'uuid', 'distinct', WeddingRule::exists(Person::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nom du groupe', 'person_ids' => 'sélection', 'person_ids.*' => 'invité'];
    }

    /**
     * @return list<string>
     */
    public function personIds(): array
    {
        /** @var list<string> $ids */
        $ids = array_values($this->safe()->array('person_ids'));

        return $ids;
    }
}
