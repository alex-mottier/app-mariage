<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domains\Guests\Public\Data\ColumnMapping;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation de la correspondance des colonnes d'un import (tâche 25) : numéro de colonne de chaque champ (le prénom est
 * obligatoire), et « la première ligne est un en-tête ». L'accès est refusé avant, par la route (`can:guests.edit`). L'Action
 * vérifie en plus que les colonnes existent dans le fichier de **cet** import.
 */
final class StartGuestImportRequest extends FormRequest
{
    private const array FIELDS = ['first_name', 'last_name', 'household', 'kind', 'email', 'phone', 'address'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'has_header' => ['required', 'boolean'],
            'mapping' => ['required', 'array'],
            'mapping.first_name' => ['required', 'integer', 'min:0', 'max:'.(config()->integer('guests.import.max_columns') - 1)],
        ];

        foreach (array_slice(self::FIELDS, 1) as $field) {
            $rules["mapping.{$field}"] = ['nullable', 'integer', 'min:0', 'max:'.(config()->integer('guests.import.max_columns') - 1)];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['mapping.first_name' => 'colonne du prénom', 'mapping' => 'correspondance des colonnes'];
    }

    public function toMapping(): ColumnMapping
    {
        $columns = [];

        foreach (self::FIELDS as $field) {
            $value = $this->input("mapping.{$field}");
            $columns[$field] = is_numeric($value) ? (int) $value : null;
        }

        return ColumnMapping::fromColumns($columns);
    }

    public function firstRowIsHeader(): bool
    {
        return $this->boolean('has_header');
    }
}
