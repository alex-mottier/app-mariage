<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Core\Internal\Event;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Le mariage vient du contexte (`WeddingContext::run`) : `wedding_id` n'est jamais posé par la factory.
 *
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    protected $model = Event::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['name' => fake()->randomElement(['Cérémonie', 'Repas', 'Brunch']), 'rsvp_enabled' => true];
    }
}
