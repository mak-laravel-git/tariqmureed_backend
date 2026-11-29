<?php

namespace App\Support;

use App\Enums\MatchState;
use App\Models\Fixture;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the home page's "Live Match Center" puts first. Among live matches: those being played before those paused
 * for a break, and within each the matches arranged in the admin dashboard in their order (a list of fixture ids
 * in the `settings` table), then the other internationals, then the rest. Results of the past week put
 * internationals first. Upcoming matches are not ranked: they are listed by date and time.
 */
final class MatchPriority
{
    /** Days back within which an international result goes before a newer one. */
    public const WINDOW_DAYS = 7;

    private const KEY = 'liveMatchOrder';

    /**
     * The ids of the matches arranged in the dashboard, the first one first.
     *
     * @return array<int, int>
     */
    public static function chosen(): array
    {
        $stored = json_decode((string) Setting::query()->where('key', self::KEY)->value('value'), true);

        return is_array($stored) ? array_values(array_map('intval', $stored)) : [];
    }

    /**
     * @param  array<int, int|string>  $ids  Fixture ids. An empty list leaves only "internationals first".
     */
    public static function save(array $ids): void
    {
        Setting::query()->updateOrCreate(
            ['key' => self::KEY],
            ['value' => json_encode(array_values(array_map('intval', $ids)))],
        );
    }

    /**
     * Orders matches in play as the website shows them. A match paused for a break goes after those being played,
     * even an arranged one; it takes its place again when play resumes.
     *
     * @param  Builder<Fixture>  $live  Filtered and not yet ordered.
     */
    public static function orderLive(Builder $live): void
    {
        $breaks = MatchState::BREAK_STATUSES;
        $live->orderByRaw('case when status in ('.implode(', ', array_fill(0, count($breaks), '?')).') then 1 else 0 end', $breaks);

        self::rank($live, self::chosen());

        $live->orderBy('starting_at')->orderBy('id');
    }

    /**
     * Orders matches by importance: the arranged ones, then internationals, then the rest. Order by time
     * afterwards.
     *
     * @param  Builder<Fixture>  $matches
     * @param  array<int, int>  $arranged  Fixture ids, the most important first.
     */
    private static function rank(Builder $matches, array $arranged = []): void
    {
        $cases = '';
        $bindings = [];

        foreach ($arranged as $position => $fixtureId) {
            $cases .= " when id = ? then {$position}";
            $bindings[] = $fixtureId;
        }

        $international = count($arranged);
        $others = $international + 1;
        $cases .= " when league_id in (select id from leagues where category = ?) then {$international}";
        $bindings[] = 'International';

        $matches->orderByRaw("case{$cases} else {$others} end", $bindings);
    }

    /**
     * The first results: those of the past week with internationals before the rest and then newest first,
     * topped up with older ones by time alone.
     *
     * @param  Builder<Fixture>  $results  Filtered and not yet ordered.
     * @return Collection<int, Fixture>
     */
    public static function takeResults(Builder $results, int $limit): Collection
    {
        $edge = now()->subDays(self::WINDOW_DAYS);

        $recent = (clone $results)->where('starting_at', '>=', $edge);
        self::rank($recent);
        $first = $recent->orderByDesc('starting_at')->limit($limit)->get();

        if ($first->count() >= $limit) {
            return $first;
        }

        $older = $results
            ->where('starting_at', '<', $edge)
            ->orderByDesc('starting_at')
            ->limit($limit - $first->count())
            ->get();

        return $first->concat($older);
    }
}
