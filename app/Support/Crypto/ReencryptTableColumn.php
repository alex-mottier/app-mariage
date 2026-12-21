<?php

declare(strict_types=1);

namespace App\Support\Crypto;

use Illuminate\Support\Facades\DB;

/**
 * Rechiffre une colonne de santé d'une table, tous mariages confondus (S13). `health:reencrypt` est une opération de
 * plateforme : elle lit la seule colonne chiffrée et la clé primaire, jamais une valeur en clair, et réécrit par `id`. Les
 * domaines ne touchent pas `DB` (TenantBypassTest) : leur source (`HealthColumn`) délègue ici, en nommant sa table.
 */
final readonly class ReencryptTableColumn
{
    public function __invoke(HealthEncrypter $encrypter, string $table, string $column): int
    {
        $count = 0;

        foreach (DB::table($table)->whereNotNull($column)->select(['id', $column])->get() as $row) {
            $payload = (string) $row->{$column};

            if ($encrypter->usesPreviousKey($payload)) {
                DB::table($table)->where('id', $row->id)->update([$column => $encrypter->reencrypt($payload)]);
                $count++;
            }
        }

        return $count;
    }
}
