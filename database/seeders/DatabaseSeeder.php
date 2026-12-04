<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Access\Public\Actions\EnsureMembership;
use App\Domains\Access\Public\MembershipPreset;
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
        $demo = Wedding::query()->firstOrCreate(['slug' => 'demo']);
        $autre = Wedding::query()->firstOrCreate(['slug' => 'autre']);

        $user = User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            User::factory()->make(['name' => 'Test User', 'email' => 'test@example.com'])->getAttributes(),
        );

        // `test@example.com` est membre des deux mariages (le sélecteur de mariage s'affiche) ; `l'Action est idempotente.
        foreach ([$demo, $autre] as $wedding) {
            app(EnsureMembership::class)($wedding, $user, MembershipPreset::Couple);
        }
    }
}
