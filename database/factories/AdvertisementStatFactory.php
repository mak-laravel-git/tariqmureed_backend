<?php

namespace Database\Factories;

use App\Models\Advertisement;
use App\Models\AdvertisementStat;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdvertisementStat>
 */
class AdvertisementStatFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'advertisement_id' => Advertisement::factory(),
            'day' => now()->toDateString(),
            'impressions' => fake()->numberBetween(1, 500),
            'clicks' => 0,
        ];
    }
}
