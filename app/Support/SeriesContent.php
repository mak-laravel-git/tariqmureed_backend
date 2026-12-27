<?php

namespace App\Support;

use App\Models\Article;
use App\Models\League;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a competition page has to offer a reader, which also decides whether search engines are invited to index it.
 */
final class SeriesContent
{
    /** A competition with fewer matches than this, and nothing else to show, is too thin to index. */
    public const MIN_MATCHES = 3;

    /**
     * The newest published stories that name the competition in their headline or summary.
     *
     * @return Collection<int, Article>
     */
    public static function news(League $league, int $limit = 6): Collection
    {
        $terms = SeriesProfiles::searchTerms($league);

        if ($terms === []) {
            return new Collection;
        }

        return Article::query()
            ->visible()
            ->with(['category', 'writer'])
            ->where(function (Builder $query) use ($terms): void {
                foreach ($terms as $term) {
                    $like = '%'.addcslashes($term, '%_\\').'%';

                    $query->orWhere('title', 'like', $like)->orWhere('summary', 'like', $like);
                }
            })
            ->latest('published_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Worth indexing when it has a few matches, a points table or a story of ours. A page with none of these shows a
     * name and a date, so it stays out of search results (and the sitemap) until it has more.
     */
    public static function isIndexable(League $league): bool
    {
        return $league->fixtures()->count() >= self::MIN_MATCHES
            || $league->standings()->exists()
            || self::news($league, 1)->isNotEmpty();
    }
}
