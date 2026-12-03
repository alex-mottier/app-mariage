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
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Refusing to seed fictitious data outside the local and testing environments.');
        }

        // Sites invités de la pile locale : https://demo.<GUEST_DOMAIN> et https://autre.<GUEST_DOMAIN> (deux sites
        // pour `make check-cookies`). Sans mariage, un site invité répond 404.
        Wedding::query()->firstOrCreate(['slug' => 'demo']);
        Wedding::query()->firstOrCreate(['slug' => 'autre']);

        User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            User::factory()->make(['name' => 'Test User', 'email' => 'test@example.com'])->getAttributes(),
        );
    }
}
