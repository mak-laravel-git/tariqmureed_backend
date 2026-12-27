<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Player;
use App\Models\Team;
use App\Models\Video;
use App\Models\Writer;
use App\Support\SeoPages;
use App\Support\SeriesContent;
use App\Support\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class SeoController extends Controller
{
    /**
     * Everything the website needs to write its <head>: the global SEO settings and the text of each page.
     */
    public function show(): JsonResponse
    {
        return response()->json(['data' => [
            'settings' => SiteSettings::public(),
            'pages' => SeoPages::resolved(),
        ]]);
    }

    /**
     * The addresses for sitemap.xml: stories search engines may index, plus the profile, team, series and match pages.
     * Teams without a current player, players without career figures, writers without a published story and series
     * without a single match are left out, and so are matches more than a day away: their pages are nearly empty.
     */
    public function sitemap(): JsonResponse
    {
        // One sitemap file may list 50,000 addresses; these limits keep the total below that.
        $slugs = fn (Builder $query, int $limit = 10000): array => $query->orderBy('slug')->limit($limit)->pluck('slug')->all();

        return response()->json(['data' => [
            'articles' => Article::query()
                ->visible()
                ->where('noindex', false)
                ->latest('published_at')
                ->limit(5000)
                ->get(['slug', 'updated_at', 'published_at'])
                ->map(fn (Article $article): array => [
                    'slug' => $article->slug,
                    'updatedAt' => $article->updated_at->toIso8601String(),
                    'publishedAt' => $article->published_at?->toIso8601String(),
                ])
                ->values(),
            'writers' => $slugs(Writer::query()->where('status', 'Active')->whereHas('articles', fn (Builder $stories) => $stories->visible())),
            'teams' => $slugs(Team::query()->withCurrentPlayers()),
            'players' => $slugs(Player::query()->withData()),
            'videos' => $slugs(Video::query()->visible()),
            'series' => League::query()->whereHas('fixtures')->orderBy('slug')->limit(10000)->get()
                ->filter(fn (League $league): bool => SeriesContent::isIndexable($league))
                ->pluck('slug')
                ->values()
                ->all(),
            // Matches of the last 30 days and the next 24 hours: older scorecards are not worth a crawl budget, and a
            // match further ahead has only its two team names to show.
            'matches' => Fixture::query()
                ->whereBetween('starting_at', [now()->subDays(30), now()->addDay()])
                ->orderBy('starting_at')
                ->limit(2000)
                ->pluck('slug')
                ->all(),
        ]]);
    }
}
