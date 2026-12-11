<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use App\Domains\Core\Public\PersonKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Une ligne de la vue Personnes (S8 : liste blanche, jamais un modèle). Ni e-mail, ni téléphone, ni régime : la liste
 * ne montre que le nécessaire pour reconnaître la personne ; le contact vient avec la fiche du foyer.
 */
#[TypeScript]
final class GuestPersonRowData extends Data
{
    /**
     * @param  list<string>  $groups  noms des groupes
     */
    public function __construct(
        public string $id,
        public string $name,
        public PersonKind $kind,
        public string $householdId,
        public string $householdName,
        public array $groups,
        public GuestResponseStatus $response,
        public bool $plusOneAllowed,
        public ?string $plusOneName,
        public ?string $plusOneOfName,
    ) {}
}
