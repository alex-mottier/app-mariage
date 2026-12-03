<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Support\Tenancy\CarriesWeddingId;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use ReflectionProperty;
use RuntimeException;

/**
 * Job de test d'un mariage : note ce que le contexte contient quand il s'exécute (fichier JSON lignes, lisible depuis
 * le processus de test même si le job tourne dans un `queue:work` à part), crée une `Note` dans le mariage courant,
 * et peut échouer après coup.
 */
final class RecordingJob implements ShouldQueue, WeddingJob
{
    use CarriesWeddingId, Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $label,
        public readonly string $outputPath,
        public readonly bool $fails = false,
    ) {
        $this->captureWedding();
    }

    public function handle(WeddingContext $context): void
    {
        $has = $context->has();
        $notes = $has ? Note::query()->count() : null;

        if ($has) {
            Note::create(['body' => $this->label]);
        }

        file_put_contents($this->outputPath, json_encode([
            'label' => $this->label,
            'pid' => getmypid(),
            'wedding' => $has ? $context->wedding()->slug : null,
            'notes_seen' => $notes,
        ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND);

        if ($this->fails) {
            throw new RuntimeException("job {$this->label} failed on purpose");
        }
    }

    /** Pour fabriquer un job « sans wedding_id » (ancien payload, expédition hors contexte). */
    public function withoutWedding(): self
    {
        return $this->withWeddingId(null);
    }

    /** Réécrit le `wedding_id` du payload (la propriété est privée : seul un payload altéré le change). */
    public function withWeddingId(?string $weddingId): self
    {
        (new ReflectionProperty($this, 'weddingId'))->setValue($this, $weddingId);

        return $this;
    }
}
