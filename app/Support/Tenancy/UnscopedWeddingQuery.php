<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use LogicException;

/**
 * Requête sur une table de mariage qui échapperait au scope `wedding_id` (S5) : retrait du scope, requête exécutée
 * sans l'avoir reçu (`getQuery()`, `newModelQuery()`), écriture qui pourrait déplacer ou écraser une ligne d'un autre
 * mariage, jointure sur une autre table de mariage. Refusée avant d'atteindre la base.
 */
final class UnscopedWeddingQuery extends LogicException
{
    public static function removedScope(): self
    {
        return new self('Refusing to remove the wedding scope from a query on a wedding table.');
    }

    public static function notScoped(string $operation, string $table): self
    {
        return new self("Refusing to run [{$operation}] on [{$table}]: the query never received the wedding scope (getQuery(), newModelQuery() or a removed scope).");
    }

    public static function forWrite(string $operation, string $reason): self
    {
        return new self("Refusing [{$operation}] on a wedding table: {$reason}.");
    }

    public static function forJoin(string $table): self
    {
        return new self("Refusing to join [{$table}] on a wedding table: it is not provably bound to the wedding (add an on() on wedding_id, or use a relation or whereHas()).");
    }
}
