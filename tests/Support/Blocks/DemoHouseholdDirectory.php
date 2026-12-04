<?php

declare(strict_types=1);

namespace App\Support\Blocks\Spike;

use App\Support\Blocks\GuestViewer;
use App\Support\Tenancy\WeddingContext;

/** JETABLE : foyers fictifs du mariage COURANT (contexte), jamais ceux d'un autre. Remplacé en tâches 24 et 31. */
final readonly class SpikeHouseholdDirectory
{
    public function __construct(private WeddingContext $context) {}

    /** Foyer `$key` s'il appartient au mariage du contexte, sinon `null` (un foyer d'un autre mariage n'existe pas ici). */
    public function viewerFor(string $key): ?GuestViewer
    {
        $household = SpikeFixtures::all()[$this->context->wedding()->slug]['households'][$key] ?? null;

        return $household === null ? null : new GuestViewer($this->context->id(), $key, $household['groups']);
    }
}
