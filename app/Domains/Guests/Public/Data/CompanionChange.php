<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

/**
 * Ce que l'invité a décidé pour l'accompagnant d'une personne de son foyer (32d) : `companion` rempli = il vient (ajout ou
 * changement de nom), `null` = la personne vient seule (le +1 est retiré). `personId` : la personne qui l'amène, relue dans le foyer
 * de la session.
 */
final readonly class CompanionChange
{
    public function __construct(public string $personId, public ?CompanionInput $companion) {}
}
