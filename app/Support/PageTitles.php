<?php

namespace App\Support;

use App\Models\Article;
use Illuminate\Support\Str;

/**
 * The names of the website's pages, for lists of visited addresses in the dashboard.
 */
final class PageTitles
{
    /**
     * The headline of a story or the name of a main page, by address. Addresses without a known name are left out.
     *
     * @param  array<int, string>  $paths
     * @return array<string, string>
     */
    public static function for(array $paths): array
    {
        $paths = collect($paths);
        $slugs = $paths->filter(fn (string $path): bool => Str::startsWith($path, '/news/'))
            ->map(fn (string $path): string => Str::after($path, '/news/'));
        $stories = Article::query()->whereIn('slug', $slugs)->pluck('title', 'slug');
        $mainPages = SeoPages::catalog();

        return $paths
            ->mapWithKeys(fn (string $path): array => [
                $path => Str::startsWith($path, '/news/')
                    ? $stories->get(Str::after($path, '/news/'))
                    : ($mainPages[$path]['label'] ?? null),
            ])
            ->filter()
            ->all();
    }
}
