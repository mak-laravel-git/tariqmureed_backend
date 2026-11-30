<?php

namespace Database\Factories;

use App\Models\TrafficVisitor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrafficVisitor>
 */
class TrafficVisitorFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'day' => now()->toDateString(),
            'visitor' => hash('sha256', fake()->unique()->uuid()),
            'device' => 'Mobile',
            'browser' => 'Chrome',
            'source' => 'Direct',
            'views' => 1,
            'last_seen_at' => now(),
        ];
    }
}
