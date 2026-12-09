<?php

declare(strict_types=1);

namespace App\Domains\Core\Internal;

use App\Support\Tenancy\BelongsToWedding;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Événement d'un mariage (S5) : cérémonie, dîner… Les heures sont celles du lieu (heure « murale », sans conversion de fuseau).
 * Le lieu est un nom et une adresse en texte ; la carte est un simple lien OpenStreetMap construit par `OpenStreetMapLink`.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $name
 * @property string|null $venue
 * @property string|null $address
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property bool $rsvp_enabled
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'venue', 'address', 'starts_at', 'ends_at', 'rsvp_enabled'])]
#[UseFactory(EventFactory::class)]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use BelongsToWedding, HasFactory, HasUuids, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'rsvp_enabled' => 'boolean',
        ];
    }
}
