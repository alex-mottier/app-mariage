<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Guests\Public\Data\AttendanceStatus;
use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Réponse d'une personne à un événement (tâche 32a, S5, S12) : une ligne par couple (événement, personne), le statut courant.
 * Les identifiants sont posés par l'Action `SubmitRsvp`, jamais en masse ; `answered_by_household_id` vient de la session
 * invité. Aucune donnée de santé.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $event_id
 * @property string $person_id
 * @property string $answered_by_household_id
 * @property AttendanceStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Attendance extends Model
{
    use BelongsToWedding, HasUuids;

    protected $table = 'attendances';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => AttendanceStatus::class];
    }
}
