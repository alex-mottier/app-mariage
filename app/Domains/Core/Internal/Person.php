<?php

declare(strict_types=1);

namespace App\Domains\Core\Internal;

use App\Domains\Core\Public\PersonKind;
use App\Support\Tenancy\BelongsToWedding;
use Database\Factories\PersonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Personne d'un mariage : marié, invité, témoin (plan : personnes unifiées). Adulte ou enfant et contact
 * (tâche 24a) ; le droit au +1 et le lien vers la personne qui amène un +1 (32c1) sont posés par des Actions, jamais assignables en masse ; le régime chiffré (S12) viendra avec sa tâche. `wedding_id` et `household_id` ne sont pas assignables en masse :
 * le mariage vient du contexte, le foyer est posé par une Action qui le charge dans le mariage.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $household_id
 * @property string $first_name
 * @property string|null $last_name
 * @property PersonKind $kind
 * @property string|null $email
 * @property string|null $phone
 * @property bool $plus_one_allowed la personne peut venir accompagnée (32c1)
 * @property string|null $plus_one_of la personne qui amène ce +1, du même foyer (32c1)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['first_name', 'last_name', 'kind', 'email', 'phone'])]
#[UseFactory(PersonFactory::class)]
class Person extends Model
{
    /** @use HasFactory<PersonFactory> */
    use BelongsToWedding, HasFactory, HasUuids, SoftDeletes;

    protected $table = 'people';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => PersonKind::class, 'plus_one_allowed' => 'boolean'];
    }

    /**
     * @return BelongsTo<Household, $this>
     */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
