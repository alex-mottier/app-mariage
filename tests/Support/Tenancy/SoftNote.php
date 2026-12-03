<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Modèle de test à suppression douce (`restoring`, `forceDeleting`) : même table que `Note`.
 *
 * @property string $id
 * @property string $wedding_id
 * @property string $body
 */
#[Fillable(['body'])]
class SoftNote extends Model
{
    use BelongsToWedding, HasUuids, SoftDeletes;

    protected $table = 'tenancy_test_notes';
}
