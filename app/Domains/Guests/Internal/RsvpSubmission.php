<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Un envoi de réponses (tâche 32a, S12), en ajout seul : une ligne écrite, jamais modifiée ni supprimée, ni par le modèle ni par une requête de masse (`RsvpSubmissionBuilder`). `answers`
 * ne contient que des identifiants et le statut (`person_id`, `event_id`, `status`) ; aucune santé, aucun texte libre. Un +1 ajouté, renommé ou
 * retiré y laisse une ligne `companion` (`added`, `renamed` ou `removed`) avec son identifiant, sans nom (m174).
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $household_id
 * @property list<array{person_id: string, event_id: string, status: string}|array{person_id: string, companion: string}> $answers
 * @property Carbon|null $created_at
 */
#[UseEloquentBuilder(RsvpSubmissionBuilder::class)]
final class RsvpSubmission extends Model
{
    use BelongsToWedding {
        performInsert as private performWeddingInsert;
    }
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'rsvp_submissions';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['answers' => 'array'];
    }

    /**
     * Seul ajout admis : celui de l'instance. Le builder refuse `insert()` sinon ; le drapeau est levé le temps de l'écriture.
     *
     * @param  Builder<static>  $query
     */
    protected function performInsert(Builder $query)
    {
        // Fermeture liée au builder : le drapeau est privé, aucun appelant ne peut le lever autrement.
        $raise = fn (bool $on) => (function () use ($on): void {
            /** @var RsvpSubmissionBuilder $this */
            $this->modelInsert = $on; // @phpstan-ignore property.private (fermeture liée au builder)
        })->call($query);

        $raise(true);

        try {
            return $this->performWeddingInsert($query);
        } finally {
            $raise(false);
        }
    }

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new LogicException('The RSVP submission log is append-only.'));
        self::deleting(static fn (): never => throw new LogicException('The RSVP submission log is append-only.'));
    }
}
