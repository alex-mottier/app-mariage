<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use Illuminate\Database\Eloquent\Model;

/**
 * Modèle sonde : une table de mariage SANS le trait `BelongsToWedding` (l'oubli que le test de couverture doit voir).
 */
final class UnscopedNote extends Model
{
    protected $table = 'tenancy_test_notes';
}
