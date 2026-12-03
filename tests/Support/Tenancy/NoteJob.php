<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Support\Tenancy\CarriesWeddingId;
use App\Support\Tenancy\WeddingJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use LogicException;
use ReflectionProperty;

/**
 * Job de test qui porte un modèle : `SerializesModels` le recharge **sans** le scope du mariage, avant tout middleware.
 */
final class NoteJob implements ShouldQueue, WeddingJob
{
    use CarriesWeddingId, Queueable;

    /** @var list<Note> */
    public array $others = [];

    public function __construct(public Note $note)
    {
        $this->captureWedding();
    }

    public function withWeddingId(string $weddingId): self
    {
        (new ReflectionProperty($this, 'weddingId'))->setValue($this, $weddingId);

        return $this;
    }

    /** Ce que le job fait d'une note : la lire et la supprimer. */
    public function handle(): string
    {
        $body = $this->note->body;
        $this->note->delete();

        return $body;
    }

    /** Comme un worker : le payload est sérialisé puis restauré (modèles rechargés sans scope). */
    public function throughPayload(): self
    {
        $restored = unserialize(serialize($this));

        return $restored instanceof self ? $restored : throw new LogicException('Payload round trip lost the job.');
    }
}
