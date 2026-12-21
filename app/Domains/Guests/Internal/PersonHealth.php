<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Support\Crypto\HealthEncrypted;
use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Santé d'une personne (34b1, S12) : ses allergies, chiffrées (`HealthEncrypted`) dans une table à part. Masquée de toute
 * sérialisation (`$hidden`), sans relation depuis `Person`, aucun attribut assignable en masse : seule l'Action
 * `RecordPersonHealth` écrit.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $person_id
 * @property string|null $allergies
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class PersonHealth extends Model
{
    use BelongsToWedding, HasUuids;

    protected $table = 'person_health';

    protected $guarded = ['*'];

    protected $hidden = ['allergies'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['allergies' => HealthEncrypted::class];
    }
}
