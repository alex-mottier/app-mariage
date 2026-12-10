<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Un groupe est convié à un événement (S5, tâche 27b). Les identifiants de l'événement et du groupe sont posés par l'Action,
 * après relecture en base dans le mariage du contexte : jamais en masse, jamais tels que le client les a envoyés.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $event_id
 * @property string $group_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class EventGroupInvitation extends Model
{
    use BelongsToWedding, HasUuids;

    protected $table = 'event_group_invitations';
}
