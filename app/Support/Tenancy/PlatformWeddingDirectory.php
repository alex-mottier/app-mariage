<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Support\Facades\DB;

/**
 * Lecture de la liste de **tous** les mariages (S5, S11) : la requête de base de `Wedding` la refuse (`RootQueryBuilder`), et
 * cette classe est la seule porte (liste blanche de `TenantBypassTest`). Elle ne lit que quatre colonnes (jamais le lieu ni une
 * donnée de santé) et ne contrôle rien elle-même : seule `ListWeddingsAsPlatformAdmin` l'appelle, après avoir revérifié
 * l'administrateur et journalisé la lecture.
 */
final readonly class PlatformWeddingDirectory
{
    /**
     * @return list<array{slug: string, partner_one: string|null, partner_two: string|null, wedding_date: string|null}>
     */
    public function __invoke(): array
    {
        $rows = [];

        foreach (DB::table('weddings')->get(['slug', 'partner_one', 'partner_two', 'wedding_date']) as $row) {
            $rows[] = [
                'slug' => (string) $row->slug,
                'partner_one' => $row->partner_one === null ? null : (string) $row->partner_one,
                'partner_two' => $row->partner_two === null ? null : (string) $row->partner_two,
                'wedding_date' => $row->wedding_date === null ? null : substr((string) $row->wedding_date, 0, 10),
            ];
        }

        return $rows;
    }

    /**
     * Un mariage désigné par son slug (fiche de la console), ou null. Mêmes colonnes, plus l'id (pour le journal) : jamais le lieu ni une donnée de santé.
     *
     * @return array{id: string, slug: string, partner_one: string|null, partner_two: string|null, wedding_date: string|null}|null
     */
    public function find(string $slug): ?array
    {
        $row = DB::table('weddings')->where('slug', $slug)->first(['id', 'slug', 'partner_one', 'partner_two', 'wedding_date']);

        if ($row === null) {
            return null;
        }

        return [
            'id' => (string) $row->id,
            'slug' => (string) $row->slug,
            'partner_one' => $row->partner_one === null ? null : (string) $row->partner_one,
            'partner_two' => $row->partner_two === null ? null : (string) $row->partner_two,
            'wedding_date' => $row->wedding_date === null ? null : substr((string) $row->wedding_date, 0, 10),
        ];
    }
}
