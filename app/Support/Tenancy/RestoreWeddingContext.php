<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Domains\Core\Internal\Wedding;
use Closure;
use Throwable;

/**
 * Middleware de job (S6) : pose le mariage du job (`wedding_id` du payload), exécute le job, puis rétablit l'état
 * d'avant, **même si le job échoue**. Un worker de file traite plusieurs jobs d'affilée : aucun ne peut hériter du
 * contexte du précédent.
 *
 * Un job sans `wedding_id`, d'un mariage disparu, ou qui n'est pas un `WeddingJob`, échoue **sans nouvel essai** :
 * c'est un défaut ou une donnée orpheline, un second essai ne le corrigerait pas.
 */
final class RestoreWeddingContext
{
    public function handle(object $job, Closure $next): mixed
    {
        $context = app(WeddingContext::class);
        $weddingId = $job instanceof WeddingJob ? $job->weddingId() : null;

        if ($weddingId === null || $weddingId === '') {
            $this->failForever($job, JobWithoutWedding::missing($job));
        }

        $wedding = Wedding::query()->find($weddingId);

        if ($wedding === null) {
            $this->failForever($job, JobWithoutWedding::unknown($job, $weddingId));
        }

        return $context->run($wedding, fn (): mixed => $next($job));
    }

    private function failForever(object $job, Throwable $exception): never
    {
        // `$job->job` : la tâche de file (présente seulement si le job passe par un worker). `fail()` la supprime
        // de la file et l'enregistre dans `failed_jobs` ; l'exception relancée ne la remet pas en file.
        if (property_exists($job, 'job') && is_object($job->job) && method_exists($job->job, 'fail')) {
            $job->job->fail($exception);
        }

        throw $exception;
    }
}
