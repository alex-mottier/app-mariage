<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Un envoi de réponses (tâche 32a, S12), en ajout seul : une ligne écrite, jamais modifiée ni supprimée par le modèle. `answers`
 * ne contient que des identifiants et le statut (`person_id`, `event_id`, `status`) ; aucune santé, aucun texte libre.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $household_id
 * @property list<array{person_id: string, event_id: string, status: string}> $answers
 * @property Carbon|null $created_at
 */
final class RsvpSubmission extends Model
{
    use BelongsToWedding, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'rsvp_submissions';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['answers' => 'array'];
    }

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new LogicException('The RSVP submission log is append-only.'));
        self::deleting(static fn (): never => throw new LogicException('The RSVP submission log is append-only.'));
    }
}
