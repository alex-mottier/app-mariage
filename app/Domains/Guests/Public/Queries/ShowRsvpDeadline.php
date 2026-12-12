<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Guests\Internal\RsvpDeadline;
use App\Domains\Guests\Public\Data\RsvpDeadlineData;

/**
 * Query : la date limite de réponse du mariage d'un foyer reconnu (tâche 38b ; lue par le site du mariage). Le foyer doit exister
 * dans le mariage du contexte (`InvitedEvents`) : foyer inconnu, mal formé, supprimé ou d'un autre mariage rend `null`, sans oracle (S5).
 * Ne charge ni les personnes ni les réponses : seulement la date et l'état (S8). Renvoie un DTO.
 */
final readonly class ShowRsvpDeadline
{
    public function __construct(private InvitedEvents $invited, private RsvpDeadline $deadline) {}

    public function __invoke(string $householdId): ?RsvpDeadlineData
    {
        if (($this->invited)($householdId) === null) {
            return null;
        }

        return new RsvpDeadlineData($this->deadline->day(), $this->deadline->isOpen());
    }
}
