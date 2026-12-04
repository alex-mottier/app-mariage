<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Domains\Access\Public\GrantSource;
use App\Domains\Access\Public\Permission;
use App\Domains\Core\Internal\Person;
use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Permission accordée à **une personne ou un groupe** du mariage (S9), en plus du préréglage de l'appartenance. Un grant
 * ne retire jamais rien. Table de mariage ordinaire : scope et gardes de `BelongsToWedding`.
 *
 * Aucun attribut n'est assignable en masse (`wedding_id`, sujet, permission, source) : ils sont posés par code, et seules
 * les Actions d'octroi (tâche 20 : on n'accorde que ce qu'on a, pas d'auto-modification) écrivent des grants. Le modèle
 * refuse un grant sans sujet ou avec deux sujets, et une permission hors catalogue.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string|null $person_id
 * @property string|null $group_id
 * @property Permission $permission
 * @property GrantSource $source
 * @property bool $locked
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[UseFactory(GrantFactory::class)]
final class Grant extends Model
{
    /** @use HasFactory<GrantFactory> */
    use BelongsToWedding, HasFactory, HasUuids;

    protected static function booted(): void
    {
        self::saving(static function (self $grant): void {
            if (($grant->person_id === null) === ($grant->group_id === null)) {
                throw new LogicException('A grant targets exactly one subject: a person or a group.');
            }
        });
    }

    /** La valeur stockée, lue sans le cast : une permission retirée du catalogue ne doit pas faire échouer la lecture. */
    public function permissionValue(): string
    {
        $value = $this->getRawOriginal('permission');

        return is_string($value) ? $value : '';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'permission' => Permission::class,
            'source' => GrantSource::class,
            'locked' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
