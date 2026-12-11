<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

/**
 * Accompagnant saisi par l'invité (32d) : prénom obligatoire, nom facultatif, texte brut. Rien d'autre : le foyer et la personne
 * qui l'amène viennent de la session et de l'Action, jamais d'ici.
 */
final readonly class CompanionInput
{
    public function __construct(public string $firstName, public ?string $lastName = null) {}
}
