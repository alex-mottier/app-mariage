<?php

declare(strict_types=1);

namespace App\Domains\Site\Public\Providers;

use App\Domains\Guests\Public\Queries\ShowRsvpDeadline;
use App\Support\Blocks\DataProviderInterface;
use App\Support\Blocks\GuestViewer;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingContextMismatch;

/**
 * Données du bloc « Répondre » (tâche 38b, S8) : la date limite de réponse et l'état (ouvert ou clos), seulement pour un
 * foyer reconnu par la session. Un visiteur anonyme ne reçoit rien (`deadline: null`, ouvert) : le lien mène à la page de réponse,
 * qui exige le foyer. Aucune réponse du foyer, aucun prénom : seulement la date.
 */
final readonly class RsvpDeadlineProvider implements DataProviderInterface
{
    public function __construct(private WeddingContext $context, private ShowRsvpDeadline $deadline) {}

    public function key(): string
    {
        return 'rsvp_deadline';
    }

    public function provide(?GuestViewer $viewer, array $props): array
    {
        if ($viewer === null) {
            return ['deadline' => null, 'open' => true];
        }

        if ($viewer->weddingId !== $this->context->id()) {
            throw WeddingContextMismatch::forContextChange($viewer->weddingId, $this->context->id());
        }

        $deadline = ($this->deadline)($viewer->householdId);

        return $deadline === null ? ['deadline' => null, 'open' => true] : ['deadline' => $deadline->deadline, 'open' => $deadline->open];
    }
}
