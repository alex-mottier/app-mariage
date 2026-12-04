<?php

declare(strict_types=1);

namespace App\Domains\Core\Internal;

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
 * Personne d'un mariage : marié, invité, témoin (plan : personnes unifiées). Schéma minimal ; la tâche 24 ajoute
 * adulte ou enfant, contact et régime chiffré (S12). `wedding_id` et `household_id` ne sont pas assignables en masse :
 * le mariage vient du contexte, le foyer est posé par une Action qui le charge dans le mariage.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string|null $household_id
 * @property string $first_name
 * @property string|null $last_name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['first_name', 'last_name'])]
#[UseFactory(PersonFactory::class)]
class Person extends Model
{
    /** @use HasFactory<PersonFactory> */
    use BelongsToWedding, HasFactory, HasUuids, SoftDeletes;

    protected $table = 'people';

    /**
     * @return BelongsTo<Household, $this>
     */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
