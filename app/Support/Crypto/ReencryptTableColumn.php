<?php

declare(strict_types=1);

namespace App\Support\Crypto;

use Illuminate\Support\Facades\DB;

/**
 * Rechiffre une colonne de santé d'une table, tous mariages confondus (S13). `health:reencrypt` est une opération de
 * plateforme : elle lit la seule colonne chiffrée et la clé primaire, jamais une valeur en clair, et réécrit par `id`, sous condition que la valeur lue soit toujours là. Les
 * domaines ne touchent pas `DB` (TenantBypassTest) : leur source (`HealthColumn`) délègue ici, en nommant sa table.
 */
final readonly class ReencryptTableColumn
{
    public function __invoke(HealthEncrypter $encrypter, string $table, string $column): int
    {
        $count = 0;

        DB::table($table)->whereNotNull($column)->select(['id', $column])->chunkById(500, function ($rows) use ($encrypter, $table, $column, &$count): void {
            foreach ($rows as $row) {
                $payload = (string) $row->{$column};

                if (! $encrypter->usesPreviousKey($payload)) {
                    continue;
                }

                // Écriture sous condition : si l'invité a effacé ou corrigé la valeur depuis la lecture, la ligne est sautée
                // (la nouvelle valeur est déjà sous la clé courante) au lieu de ressusciter l'ancienne.
                $count += DB::table($table)
                    ->where('id', $row->id)
                    ->where($column, $payload)
                    ->update([$column => $encrypter->reencrypt($payload)]);
            }
        }, 'id');

        return $count;
    }
}
