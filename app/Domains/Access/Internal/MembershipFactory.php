<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Domains\Access\Public\MembershipPreset;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Dans `Internal` (et non dans `database/factories`) : le code hors des domaines ne référence jamais un `Internal`.
 * Le mariage vient du contexte (`WeddingContext::run`) : `wedding_id` n'est jamais posé par la factory.
 *
 * @extends Factory<Membership>
 */
class MembershipFactory extends Factory
{
    protected $model = Membership::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'preset' => MembershipPreset::Couple,
        ];
    }

    public function coOrganizer(): static
    {
        return $this->state(['preset' => MembershipPreset::CoOrganizer]);
    }
}
