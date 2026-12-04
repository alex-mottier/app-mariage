<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Le mariage vient du contexte (`WeddingContext::run`) : `wedding_id` n'est jamais posé par la factory.
 *
 * @extends Factory<Group>
 */
class GroupFactory extends Factory
{
    protected $model = Group::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['name' => fake()->unique()->words(2, true)];
    }
}
