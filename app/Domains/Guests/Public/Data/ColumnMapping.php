<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Correspondance des colonnes du tableur avec les champs d'un invité : le numéro (à partir de 0) de la colonne de chaque
 * champ, ou `null` s'il n'y en a pas. Le prénom est le seul champ obligatoire.
 */
#[TypeScript]
final class ColumnMapping extends Data
{
    public function __construct(
        public ?int $firstName,
        public ?int $lastName,
        public ?int $household,
        public ?int $kind,
        public ?int $email,
        public ?int $phone,
        public ?int $address = null,
    ) {}

    /**
     * @return array<string, int|null>
     */
    public function toColumns(): array
    {
        return [
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'household' => $this->household,
            'kind' => $this->kind,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
        ];
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public static function fromColumns(array $columns): self
    {
        $column = static fn (string $key): ?int => is_int($columns[$key] ?? null) ? $columns[$key] : null;

        return new self(
            $column('first_name'),
            $column('last_name'),
            $column('household'),
            $column('kind'),
            $column('email'),
            $column('phone'),
            $column('address'),
        );
    }
}
