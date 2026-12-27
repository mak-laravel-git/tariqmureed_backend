<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Video;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A clip on the Videos page, the home page highlights and a video's own page.
 *
 * @mixin Video
 */
class VideoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'description' => $this->description,
            'thumbnail' => $this->thumbnail ?: $this->linkThumbnail() ?: ArticleResource::PLACEHOLDER_IMAGE,
            'category' => $this->category,
            'duration' => (string) $this->duration,
            'publishedAt' => $this->published_at?->toIso8601String(),
            'views' => $this->readableViews(),
            'source' => $this->source,
            'url' => $this->url,
        ];
    }

    /**
     * "950", "1.2K", "3.4M". Written out here because the PHP intl extension (used by Number::abbreviate) may be missing.
     */
    private function readableViews(): string
    {
        $views = (int) $this->views;

        return match (true) {
            $views >= 1_000_000 => rtrim(rtrim(number_format($views / 1_000_000, 1), '0'), '.').'M',
            $views >= 1_000 => rtrim(rtrim(number_format($views / 1_000, 1), '0'), '.').'K',
            default => (string) $views,
        };
    }
}
