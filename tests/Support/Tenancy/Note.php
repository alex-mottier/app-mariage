<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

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
}
