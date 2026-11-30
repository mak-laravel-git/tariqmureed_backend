<?php

namespace Database\Factories;

use App\Models\TrafficPage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrafficPage>
 */
class TrafficPageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'day' => now()->toDateString(),
            'path' => '/'.fake()->unique()->slug(),
            'views' => fake()->numberBetween(1, 500),
        ];
    }
}
