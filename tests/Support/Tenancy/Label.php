<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle global de test (table sans `wedding_id`, sans scope).
 *
 * @property string $id
 * @property string $name
 */
final class Label extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'tenancy_test_labels';

    protected $guarded = [];
}
