<?php

declare(strict_types=1);

namespace Tests\Support\Crypto;

use App\Support\Crypto\HealthEncrypted;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle de test (table `health_crypto_test_rows`, hors mariage) : une colonne santé chiffrée par le cast.
 *
 * @property string|null $allergies
 */
final class HealthNote extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'health_crypto_test_rows';

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['allergies'];

    protected function casts(): array
    {
        return ['allergies' => HealthEncrypted::class];
    }
}
