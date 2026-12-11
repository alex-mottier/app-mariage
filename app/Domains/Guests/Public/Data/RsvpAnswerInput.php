<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

/**
 * Une réponse envoyée : une personne du foyer, un événement, vient ou non. Seuls ces trois champs existent : une allergie ou un
 * texte libre n'a nulle part où passer (S12).
 */
final readonly class RsvpAnswerInput
{
    public function __construct(public string $personId, public string $eventId, public bool $attending) {}
}
