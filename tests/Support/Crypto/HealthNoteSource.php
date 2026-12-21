<?php

declare(strict_types=1);

namespace Tests\Support\Crypto;

use App\Support\Crypto\HealthColumn;
use App\Support\Crypto\HealthEncrypter;
use App\Support\Crypto\ReencryptTableColumn;

/**
 * Source de test pour `health:reencrypt` : réécrit la colonne `allergies` de `health_crypto_test_rows`.
 */
final class HealthNoteSource implements HealthColumn
{
    public function label(): string
    {
        return 'health_crypto_test_rows.allergies';
    }

    public function columns(): array
    {
        return [HealthNote::class => ['allergies']];
    }

    public function reencrypt(HealthEncrypter $encrypter): int
    {
        return (new ReencryptTableColumn)($encrypter, 'health_crypto_test_rows', 'allergies');
    }
}
