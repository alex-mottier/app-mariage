<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Seconde table scopée de test (jointures).
 *
 * @property string $id
 * @property string $wedding_id
 * @property string $note_id
 * @property string $name
 */
#[Fillable(['note_id', 'name'])]
class Tag extends Model
{
    use BelongsToWedding, HasUuids;

    protected $table = 'tenancy_test_tags';
}
