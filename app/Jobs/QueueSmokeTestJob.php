<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Job de contrôle de l'environnement : prouve qu'un job passe par le conteneur `worker`.
 * Ne porte aucune donnée métier ni de mariage (le contexte wedding_id arrive avec la tâche 15).
 */
class QueueSmokeTestJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $reference) {}

    public function handle(): void
    {
        Log::info('queue smoke test job processed', [
            'reference' => $this->reference,
            'host' => gethostname(),
            'pid' => getmypid(),
        ]);
    }
}
