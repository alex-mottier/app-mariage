<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use Illuminate\Support\Facades\DB;

/**
 * Unique porte des tests vers la table `weddings` hors de `Wedding` (qui refuse de lister les mariages). Un oracle qui ne
 * dépend pas de la garde testée : les tests ne sont pas livrés, jamais d'équivalent dans `app/`.
 */
final class WeddingRows
{
    /**
     * @return array<int, mixed>
     */
    public static function slugs(): array
    {
        return DB::table('weddings')->orderBy('slug')->pluck('slug')->all();
    }

    public static function count(): int
    {
        return DB::table('weddings')->count();
    }
}
