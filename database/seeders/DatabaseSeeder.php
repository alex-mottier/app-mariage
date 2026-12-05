<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Access\Public\Actions\EnsureMembership;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Core\Public\PersonKind;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;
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
        $demo = $this->identified('demo', 'Léa', 'Marc', '2027-06-13', 'Cully, Lavaux');
        $autre = $this->identified('autre', 'Sofia', 'Nathan', '2027-04-24', 'Gruyères');

        $user = User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            User::factory()->make(['name' => 'Test User', 'email' => 'test@example.com'])->getAttributes(),
        );

        // `test@example.com` est membre des deux mariages (le sélecteur de mariage s'affiche) ; `l'Action est idempotente.
        foreach ([$demo, $autre] as $wedding) {
            app(EnsureMembership::class)($wedding, $user, MembershipPreset::Couple);
        }

        $this->guests($demo);
    }

    /**
     * Quelques invités fictifs pour le mariage `demo` (tâche 24a), seulement si le mariage n'en a aucun : une base déjà
     * semée ou des invités ajoutés à la main ne sont pas touchés.
     */
    private function guests(Wedding $wedding): void
    {
        app(WeddingContext::class)->run($wedding, function (): void {
            if (Person::query()->exists()) {
                return;
            }

            $households = [
                'Famille Rochat' => [['Claire', 'Rochat', PersonKind::Adult], ['Julien', 'Rochat', PersonKind::Adult], ['Zoé', 'Rochat', PersonKind::Child]],
                'Famille Nguyen' => [['Anh', 'Nguyen', PersonKind::Adult], ['Mai', 'Nguyen', PersonKind::Adult]],
                'Famille Martin' => [['Marie', 'Martin', PersonKind::Adult], ['Paul', 'Martin', PersonKind::Adult]],
                'Hugo Bernard' => [['Hugo', 'Bernard', PersonKind::Adult]],
            ];

            foreach ($households as $name => $members) {
                $household = Household::query()->create(['name' => $name]);

                foreach ($members as [$firstName, $lastName, $kind]) {
                    Person::query()->create(['first_name' => $firstName, 'last_name' => $lastName, 'kind' => $kind])
                        ->forceFill(['household_id' => $household->id])->save();
                }
            }

            Person::query()->create(['first_name' => 'Anouk', 'last_name' => 'Zeller']);
        });
    }

    /**
     * Crée le mariage fictif s'il manque, et renseigne ses prénoms, sa date et son lieu s'ils sont vides (une base déjà semée
     * avant la tâche 18d les reçoit sans `migrate:fresh`) ; un mariage déjà renseigné n'est pas modifié.
     */
    private function identified(string $slug, string $partnerOne, string $partnerTwo, string $date, string $venue): Wedding
    {
        $wedding = Wedding::query()->firstOrCreate(['slug' => $slug], [
            'partner_one' => $partnerOne,
            'partner_two' => $partnerTwo,
            'wedding_date' => $date,
            'venue' => $venue,
        ]);

        if ($wedding->partner_one === null && $wedding->partner_two === null && $wedding->wedding_date === null) {
            app(WeddingContext::class)->run($wedding, fn (): bool => $wedding->forceFill([
                'partner_one' => $partnerOne,
                'partner_two' => $partnerTwo,
                'wedding_date' => $date,
                'venue' => $wedding->venue ?? $venue,
            ])->save());
        } elseif ($wedding->venue === null) {
            app(WeddingContext::class)->run($wedding, fn (): bool => $wedding->forceFill(['venue' => $venue])->save());
        }

        if (! $wedding->isPublished()) {
            app(WeddingContext::class)->run($wedding, fn (): bool => $wedding->forceFill(['published_at' => now()])->save());
        }

        return $wedding;
    }
}
