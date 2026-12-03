<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Données fictives de développement (jamais de vraies personnes). Idempotent.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Refusing to seed fictitious data in production.');
        }

        // Mariage de la pile locale : https://demo.<GUEST_DOMAIN> (sans lui, le site invité répond 404).
        Wedding::query()->firstOrCreate(['slug' => 'demo']);

        User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            User::factory()->make(['name' => 'Test User', 'email' => 'test@example.com'])->getAttributes(),
        );
    }
}
