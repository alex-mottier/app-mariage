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
        return new self("Refusing to run [{$operation}] on [{$table}]: this query never received the wedding scope. Start from Model::query() (or a relation) instead of getQuery(), newModelQuery() or a query built by hand.");
    }

    public static function forWrite(string $operation, string $reason): self
    {
        return new self("Refusing [{$operation}] on a wedding table: {$reason}.");
    }

    public static function forJoin(string $joined, string $base): self
    {
        return new self("Refusing to join [{$joined}] on [{$base}]: a wedding table is joined only by exactly `on {$joined}.wedding_id = {$base}.wedding_id` (operator =, two different tables, no orOn). Relations do it for you (hasMany, belongsTo, belongsToMany through a wedding pivot); hasManyThrough is not supported: chain two relations or use whereHas().");
    }

    public static function forSubQuery(string $table): self
    {
        return new self("Refusing a sub-query on [{$table}] that is not a scoped Eloquent builder: use Model::query() (or a relation) as the sub-query, never a closure or a query built by hand.");
    }

    public static function forFrom(string $reason): self
    {
        return new self("Refusing to change the table of a wedding query: {$reason}.");
    }

    public static function forRootListing(string $operation, string $table): self
    {
        return new self("Refusing [{$operation}] on [{$table}]: a query on this table must designate its owner (weddings: where slug = … or id = …; memberships: where user_id = …), without or, and only reads. The list of rows is not available to the application.");
    }
}
