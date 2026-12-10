<?php

declare(strict_types=1);

namespace Tests\Support\Crypto;

use App\Support\Crypto\HealthColumn;
use App\Support\Crypto\HealthEncrypter;
use Illuminate\Support\Facades\DB;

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
        $count = 0;

        foreach (DB::table('health_crypto_test_rows')->whereNotNull('allergies')->get() as $row) {
            $payload = (string) $row->allergies;

            if ($encrypter->usesPreviousKey($payload)) {
                DB::table('health_crypto_test_rows')->where('id', $row->id)->update(['allergies' => $encrypter->reencrypt($payload)]);
                $count++;
            }
        }

        return $count;
    }
}
