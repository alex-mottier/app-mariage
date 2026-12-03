<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Domains\Core\Internal\Wedding;
use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Str;
use ReflectionObject;
use Throwable;

/**
 * Middleware de job (S6) : pose le mariage du job (`wedding_id` du payload), exécute le job, puis rétablit l'état
 * d'avant, **même si le job échoue**. Un worker de file traite plusieurs jobs d'affilée : aucun ne peut hériter du
 * contexte du précédent.
 *
 * Avant d'exécuter, il vérifie que **chaque modèle de mariage porté par le job** (propriétés, tableaux, collections,
 * objets imbriqués) appartient bien au mariage du job : `SerializesModels` recharge les modèles **sans** le scope du
 * mariage, donc un `wedding_id` réécrit vers B laisserait lire et supprimer la note de A.
 *
 * Un job sans `wedding_id` (ou mal formé), d'un mariage disparu, qui n'est pas un `WeddingJob`, ou qui porte un modèle
 * d'un autre mariage, échoue **sans nouvel essai** : c'est un défaut ou une donnée orpheline.
 *
 * Mailable et notification en file : Laravel met en file `SendQueuedMailable` / `SendQueuedNotifications`, qui
 * enveloppent l'objet ; le `wedding_id` est lu sur l'objet enveloppé. Un listener en file n'a pas d'état à lire : ils
 * sont interdits dans `app/Domains` (un listener synchrone expédie un `WeddingJob`).
 */
final class RestoreWeddingContext
{
    private const int MAX_DEPTH = 8;

    public function handle(object $job, Closure $next): mixed
    {
        $context = app(WeddingContext::class);
        $carrier = $this->carrier($job);
        $weddingId = $carrier?->weddingId();

        if ($weddingId === null || $weddingId === '') {
            $this->failForever($job, JobWithoutWedding::missing($job));
        }

        if (! Str::isUuid($weddingId)) {
            $this->failForever($job, JobWithoutWedding::malformed($job));
        }

        $wedding = Wedding::query()->find($weddingId);

        if ($wedding === null) {
            $this->failForever($job, JobWithoutWedding::unknown($job, $weddingId));
        }

        $this->assertModelsBelongTo($job, $weddingId, $job);

        return $context->run($wedding, fn (): mixed => $next($job));
    }

    /**
     * L'objet qui porte le `wedding_id` : le job lui-même, ou le mailable / la notification qu'il enveloppe.
     */
    private function carrier(object $job): ?WeddingJob
    {
        if ($job instanceof WeddingJob) {
            return $job;
        }

        $wrapped = match (true) {
            $job instanceof SendQueuedMailable => $job->mailable,
            $job instanceof SendQueuedNotifications => $job->notification,
            default => null,
        };

        return $wrapped instanceof WeddingJob ? $wrapped : null;
    }

    /**
     * Parcourt ce que le job porte : propriétés (privées des classes parentes comprises), tableaux, collections, objets
     * imbriqués, et relations chargées de chaque modèle. Au-delà de `MAX_DEPTH`, un tableau ou un objet restant fait
     * **échouer** le job : on ne laisse jamais passer ce qu'on n'a pas pu vérifier.
     *
     * @param  array<int, true>  $seen  identifiants des objets déjà parcourus (références circulaires)
     */
    private function assertModelsBelongTo(object $job, string $weddingId, mixed $value, int $depth = 0, array &$seen = []): void
    {
        if (is_array($value) ? $value === [] : ! is_object($value)) {
            return;
        }

        if (is_object($value) && (isset($seen[spl_object_id($value)]) || $this->isOpaque($value))) {
            return;
        }

        if ($depth > self::MAX_DEPTH) {
            $this->failForever($job, JobWithoutWedding::tooDeep($job));
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                $this->assertModelsBelongTo($job, $weddingId, $item, $depth + 1, $seen);
            }

            return;
        }

        $seen[spl_object_id($value)] = true;

        if ($value instanceof Model) {
            $this->assertModelBelongsTo($job, $weddingId, $value);

            foreach ($value->getRelations() as $relation) {
                $this->assertModelsBelongTo($job, $weddingId, $relation, $depth + 1, $seen);
            }

            return;
        }

        for ($class = new ReflectionObject($value); $class !== false; $class = $class->getParentClass()) {
            foreach ($class->getProperties() as $property) {
                // Chaque classe de la chaîne ne lit que ce qu'elle déclare : les propriétés privées d'un parent y sont.
                if ($property->getDeclaringClass()->getName() === $class->getName() && $property->isInitialized($value)) {
                    $this->assertModelsBelongTo($job, $weddingId, $property->getValue($value), $depth + 1, $seen);
                }
            }
        }
    }

    /** Ce qu'on ne parcourt jamais : le conteneur, la tâche de file, une closure. */
    private function isOpaque(object $value): bool
    {
        return $value instanceof Closure || $value instanceof Container || $value instanceof Job;
    }

    private function assertModelBelongsTo(object $job, string $weddingId, Model $model): void
    {
        $owner = match (true) {
            $model instanceof Wedding => $model->getKey(),
            in_array(BelongsToWedding::class, class_uses_recursive($model), true) => $model->getAttribute('wedding_id'),
            default => $weddingId,
        };

        if ($owner !== $weddingId) {
            $this->failForever($job, JobWithoutWedding::foreignModel($job, $model::class, is_string($owner) ? $owner : get_debug_type($owner)));
        }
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
