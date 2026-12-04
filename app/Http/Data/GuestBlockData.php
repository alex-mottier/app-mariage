<?php

declare(strict_types=1);

namespace App\Http\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Un bloc du site invité tel que le navigateur le reçoit (S8) : déjà filtré par audience, sans `enabled` ni
 * `audience`, avec les données du foyer courant seulement. Rien d'un autre foyer ni d'un autre mariage. Une section ou sous-section porte ses colonnes (blocs déjà filtrés).
 */
#[TypeScript]
final class GuestBlockData extends Data
{
    /**
     * @param  array<string, mixed>  $props
     * @param  array<string, mixed>|null  $data
     * @param  array<int, array<int, GuestBlockData>>|null  $columns  conteneurs seulement : le contenu de chaque colonne utilisée
     */
    public function __construct(
        public string $id,
        public string $type,
        public array $props,
        public ?array $data,
        public ?array $columns = null,
    ) {}
}
