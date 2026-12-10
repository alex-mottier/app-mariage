<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Exception par personne (S5, tâche 27b) : `invited` vrai = invitée en plus de son groupe, faux = pas invitée malgré
 * son groupe. Les identifiants sont posés par l'Action, relus en base dans le mariage du contexte.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $event_id
 * @property string $person_id
 * @property bool $invited
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class EventPersonException extends Model
{
    use BelongsToWedding, HasUuids;

    protected $table = 'event_person_exceptions';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['invited' => 'boolean'];
    }
}
