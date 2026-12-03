<?php

declare(strict_types=1);

namespace App\Domains\Core\Internal;

use App\Domains\Core\Public\Exceptions\InvalidWeddingSlug;
use App\Support\Hosts\Slug;
use Database\Factories\WeddingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Un mariage = un locataire (S5). Racine du multi-mariages : non scopé (c'est lui qui définit le contexte).
 *
 * Le slug est validé à chaque écriture avec `App\Support\Hosts\Slug`, la même source que la contrainte de la route
 * des sites invités : un mariage créé est toujours joignable. Ce garde est sur le modèle (et non dans une Action
 * ou un formulaire) pour que la factory, le seeder et tinker n'y échappent pas.
 *
 * @property string $id UUIDv7
 * @property string $slug
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['slug'])]
#[UseFactory(WeddingFactory::class)]
class Wedding extends Model
{
    /** @use HasFactory<WeddingFactory> */
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        static::saving(function (self $wedding): void {
            if ($wedding->isDirty('slug') && ! Slug::isValid($wedding->slug)) {
                throw InvalidWeddingSlug::for($wedding->slug);
            }
        });
    }

    /**
     * Le back-office adresse un mariage par son slug (`/w/{wedding}`), pas par son id : voir ADR 003.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
