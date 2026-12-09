<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Models\User;

/**
 * Action : ajoute une personne à un groupe du mariage du contexte (S9). Un groupe peut porter des grants : l'ajout
 * accorde donc ces droits. Cas d'une personne de `AddPeopleToGroup`, qui porte les règles (`guests.edit`, jamais soi-même,
 * on n'accorde que ce qu'on a, journal d'audit, refus journalisés sans la personne visée).
 */
final readonly class AddPersonToGroup
{
    public function __construct(private AddPeopleToGroup $addPeople) {}

    public function __invoke(User $actor, string $groupId, string $personId): void
    {
        ($this->addPeople)($actor, $groupId, [$personId]);
    }
}
