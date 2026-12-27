<?php

declare(strict_types=1);

namespace App\Domains\Core\Internal;

use App\Support\Tenancy\BelongsToWedding;
use Database\Factories\HouseholdFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Foyer d'un mariage (S5). Contact du foyer (tâche 24a) et adresse postale (57a) ; les relances viendront avec les tâches suivantes.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address Adresse postale en texte libre (57a), facultative
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'email', 'phone', 'address'])]
#[UseFactory(HouseholdFactory::class)]
class Household extends Model
{
    /** @use HasFactory<HouseholdFactory> */
    use BelongsToWedding, HasFactory, HasUuids, SoftDeletes;

    /**
     * @return HasMany<Person, $this>
     */
    public function people(): HasMany
    {
        return $this->hasMany(Person::class);
    }
}
