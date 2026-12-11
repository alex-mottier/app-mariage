<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Support\Tenancy\WeddingContext;
use InvalidArgumentException;

/**
 * Action : fixe, change ou retire (`null`) la date limite de réponse du mariage du contexte (tâche 32a). Un jour au format `Y-m-d`,
 * dernier jour compris ; tout autre format est refusé. Aucun écran ne l'appelle encore (le réglage vient avec le back-office des
 * réponses) : le seeder de démo la pose.
 *
 * @throws InvalidArgumentException
 */
final readonly class SetRsvpDeadline
{
    public function __construct(private WeddingContext $context) {}

    public function __invoke(?string $day): void
    {
        if ($day !== null && (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1 || date('Y-m-d', (int) strtotime($day)) !== $day)) {
            throw new InvalidArgumentException('The RSVP deadline must be a valid Y-m-d date.');
        }

        $wedding = $this->context->wedding();
        $wedding->forceFill(['rsvp_deadline' => $day])->save();
    }
}
