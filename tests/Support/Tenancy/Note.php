<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Modèle de test du trait `BelongsToWedding` : aucun modèle métier n'existe encore (table `tenancy_test_notes`,
 * créée par `Tests\Support\Tenancy\NoteTable`, jamais par une migration).
 *
 * @property string $id
 * @property string $wedding_id
 * @property string $body
 */
#[Fillable(['body'])]
class Note extends Model
{
    use BelongsToWedding, HasUuids;

    protected $table = 'tenancy_test_notes';

    /**
     * Patron d'un pivot de mariage : la table du pivot porte `wedding_id` (voir `WeddingBelongsToMany`).
     *
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'tenancy_test_note_tag', 'note_id', 'tag_id');
    }

    /**
     * Pivot ordinaire : aucune colonne `wedding_id`.
     *
     * @return BelongsToMany<Tag, $this>
     */
    public function plainTags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'tenancy_test_note_tag_plain', 'note_id', 'tag_id');
    }

    /**
     * Pivot de mariage vers un modèle global (sans scope).
     *
     * @return BelongsToMany<Label, $this>
     */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class, 'tenancy_test_note_label', 'note_id', 'label_id');
    }

    /**
     * `hasManyThrough` n'est pas pris en charge entre tables de mariage : la jointure est refusée.
     *
     * @return HasManyThrough<Tag, SoftNote, $this>
     */
    public function throughTags(): HasManyThrough
    {
        return $this->hasManyThrough(Tag::class, SoftNote::class, 'id', 'note_id');
    }
}
