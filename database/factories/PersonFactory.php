<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Le mariage vient du contexte (`WeddingContext::run`) : `wedding_id` n'est jamais posé par la factory.
 *
 * @extends Factory<Person>
 */
class PersonFactory extends Factory
{
    protected $model = Person::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'household_id' => Household::factory(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'kind' => PersonKind::Adult,
        ];
    }

    public function child(): static
    {
        return $this->state(['kind' => PersonKind::Child]);
    }
}
