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
}
