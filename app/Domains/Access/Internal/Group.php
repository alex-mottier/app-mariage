<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Domains\Core\Internal\Person;
use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Groupe de personnes d'un mariage (S5). Un groupe peut porter des grants (`Grant`) : y ajouter une personne lui accorde
 * ces permissions, donc l'ajout suit la règle « on n'accorde que ce qu'on a » (S9, tâche 20). Socle minimal : la tâche 26
 * ajoute l'interface et l'ajout en masse.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name'])]
#[UseFactory(GroupFactory::class)]
final class Group extends Model
{
    /** @use HasFactory<GroupFactory> */
    use BelongsToWedding, HasFactory, HasUuids;

    protected $table = 'groups';

    /**
     * @return BelongsToMany<Person, $this>
     */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'group_person')->withTimestamps();
    }
}
