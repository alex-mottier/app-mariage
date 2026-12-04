<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Appartenance d'un compte à **un** mariage (S5, S9). Table de mariage ordinaire : scope et gardes de
 * `BelongsToWedding`, donc toute lecture ou écriture se fait dans le contexte du mariage. La question « quels mariages
 * pour ce compte ? » traverse les mariages et passe par `MembershipIndex` (lecture seule), jamais par ce modèle.
 *
 * Aucun attribut n'est assignable en masse (`wedding_id` vient du contexte ; `user_id`, `person_id` et surtout `preset`,
 * qui porte les droits, sont posés par code dans les Actions : S9).
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $user_id
 * @property string|null $person_id
 * @property MembershipPreset $preset
 * @property Carbon|null $pinned_at Épinglé par ce compte (l'ordre des épinglés), null sinon
 * @property Carbon|null $last_opened_at Dernière ouverture du mariage par ce compte (les récents)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[UseFactory(MembershipFactory::class)]
final class Membership extends Model
{
    /** @use HasFactory<MembershipFactory> */
    use BelongsToWedding, HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'preset' => MembershipPreset::class,
            'pinned_at' => 'datetime:Y-m-d H:i:s.u',
            'last_opened_at' => 'datetime:Y-m-d H:i:s.u',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
