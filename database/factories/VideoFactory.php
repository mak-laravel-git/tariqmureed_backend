<?php

namespace Database\Factories;

use App\Models\Video;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Video>
 */
class VideoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->unique()->sentence(5);

        return [
            'title' => $title,
            'slug' => Str::slug($title),
            'category' => 'Highlights',
            'description' => fake()->paragraph(),
            'source' => Video::FILE,
            'url' => 'https://example.com/storage/media/videos/'.Str::random(8).'.mp4',
            'thumbnail' => null,
            'duration' => '3:45',
            'status' => Video::PUBLISHED,
            'is_featured' => false,
            'published_at' => now()->subHour(),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => ['status' => Video::DRAFT, 'published_at' => null]);
    }

    public function link(): static
    {
        return $this->state(fn (): array => ['source' => Video::LINK, 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']);
    }
}
