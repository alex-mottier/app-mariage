<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\WeddingContext;

/**
 * Date limite de réponse du mariage du contexte (tâche 32a). Le dernier jour est compris : on peut répondre jusqu'à 23 h 59 de ce
 * jour, à l'heure de `guests.rsvp_timezone` (le lieu des mariages de la phase 1). Sans date : toujours ouvert.
 */
final readonly class RsvpDeadline
{
    public function __construct(private WeddingContext $context) {}

    public function day(): ?string
    {
        return $this->wedding()->rsvp_deadline?->format('Y-m-d');
    }

    public function isOpen(): bool
    {
        $day = $this->day();

        return $day === null || now(config()->string('guests.rsvp_timezone', 'Europe/Zurich'))->format('Y-m-d') <= $day;
    }

    private function wedding(): Wedding
    {
        return $this->context->wedding();
    }
}
