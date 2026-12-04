<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Core\Internal\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Wedding>
 */
class WeddingFactory extends Factory
{
    protected $model = Wedding::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => 'm'.fake()->unique()->numerify('########'),
        ];
    }

    /**
     * Site du mariage en ligne : sans cet état, son sous-domaine répond 404 (tâche 30).
     */
    public function published(): static
    {
        return $this->state(fn (): array => ['published_at' => now()]);
    }
}
