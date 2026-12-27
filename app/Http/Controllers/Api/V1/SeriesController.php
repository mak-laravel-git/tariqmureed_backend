<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ArticleResource;
use App\Http\Resources\Api\V1\MatchResource;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Standing;
use App\Models\Team;
use App\Support\LeagueSchedules;
use App\Support\SeriesContent;
use App\Support\SeriesProfiles;
use App\Support\TeamColors;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class SeriesController extends Controller
{
    /**
     * Series and tournaments grouped by current / upcoming / completed.
     */
    public function index(Request $request): JsonResponse
    {
        if ($request->query('scope') === 'all') {
            return $this->allCompetitions();
        }

        $schedules = LeagueSchedules::all();

        $items = League::query()
            ->where('is_featured', true)
            ->whereIn('id', $schedules->keys())
            ->orderByRaw('sort_order is null')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (League $league): array => [
                'slug' => $league->slug,
                'name' => $league->name,
                'badge' => TeamColors::shortName($league->name, $league->code),
                'colors' => TeamColors::for($league->name),
                'image' => $league->logo(),
                'status' => $schedules[$league->id]['status'],
                'description' => trim(($league->category ?? 'Cricket').' '.($league->format ?? '').' series'),
                'group' => $schedules[$league->id]['group'],
            ])
            ->sortBy(fn (array $item): int => ['current' => 0, 'upcoming' => 1, 'completed' => 2][$item['group']])
            ->values();

        return response()->json(['data' => [
            'groups' => [
                ['slug' => 'current', 'name' => 'Current'],
                ['slug' => 'upcoming', 'name' => 'Upcoming'],
                ['slug' => 'completed', 'name' => 'Completed'],
            ],
            'items' => $items,
        ]]);
    }

    /**
     * Every competition that has matches, shown or hidden on the series strip, grouped for the menus: international,
     * franchise leagues, domestic, women's and ICC events. Each competition is listed under one group only.
     */
    private function allCompetitions(): JsonResponse
    {
        $schedules = LeagueSchedules::all();
        $groups = SeriesProfiles::groups();
        $order = array_flip(array_keys($groups));

        $items = League::query()
            ->whereIn('id', $schedules->keys())
            ->orderByRaw('sort_order is null')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (League $league): array => [
                'slug' => $league->slug,
                'name' => $league->name,
                'badge' => TeamColors::shortName($league->name, $league->code),
                'colors' => TeamColors::for($league->name),
                'image' => $league->logo(),
                'status' => $schedules[$league->id]['status'],
                'description' => trim(($league->category ?? 'Cricket').' '.($league->format ?? '').' series'),
                'group' => SeriesProfiles::group($league),
                'current' => $schedules[$league->id]['group'] === 'current',
            ])
            ->sortBy([
                fn (array $a, array $b): int => $order[$a['group']] <=> $order[$b['group']],
                fn (array $a, array $b): int => $b['current'] <=> $a['current'],
            ])
            ->map(fn (array $item): array => Arr::except($item, 'current'))
            ->values();

        return response()->json(['data' => [
            'groups' => collect($groups)->map(fn (string $name, string $slug): array => ['slug' => $slug, 'name' => $name])->values(),
            'items' => $items,
        ]]);
    }

    public function show(string $slug): JsonResponse
    {
        $league = League::query()->where('slug', $slug)->firstOrFail();
        $schedule = LeagueSchedules::all([$league->id])->get($league->id);
        $relations = ['league', 'localTeam', 'visitorTeam', 'venue'];

        $standings = Standing::query()
            ->with('team')
            ->where('league_id', $league->id)
            ->when($league->current_season_id, fn (Builder $query, int $season) => $query->where('season_id', $season))
            ->orderBy('position')
            ->get();

        $teamIds = Fixture::query()->where('league_id', $league->id)->get(['local_team_id', 'visitor_team_id'])
            ->flatMap(fn (Fixture $fixture): array => [$fixture->local_team_id, $fixture->visitor_team_id])
            ->unique();
        $teams = Team::query()->whereIn('id', $teamIds)->whereNotIn('name', ['TBC', 'TBA'])->orderBy('name')->pluck('name')->values();

        return response()->json(['data' => [
            'slug' => $league->slug,
            'name' => $league->name,
            'abbreviation' => TeamColors::shortName($league->name, $league->code),
            'image' => $league->logo(),
            'status' => $schedule['status'] ?? 'Completed',
            'dateline' => $schedule
                ? LeagueSchedules::dateRange($schedule['first'], $schedule['last']).($league->category ? " · {$league->category}" : '')
                : 'Dates to be announced',
            'region' => SeriesProfiles::groupName($league),
            'indexable' => SeriesContent::isIndexable($league),
            'overview' => $this->overview($league, $schedule, $standings, $teams->count()),
            'facts' => $this->facts($league, $schedule, $standings, $teams->count()),
            'related' => $this->related($league),
            'upcoming' => MatchResource::collection(
                Fixture::query()->with($relations)->where('league_id', $league->id)->upcoming()->orderBy('starting_at')->limit(5)->get(),
            ),
            'matches' => MatchResource::collection($this->seriesMatches($league)),
            'pointsTable' => $standings->map(fn (Standing $row): array => [
                'position' => $row->position,
                'team' => $row->team?->name ?? 'Team '.$row->team_id,
                'played' => $row->played,
                'won' => $row->won,
                'lost' => $row->lost,
                'noResult' => $row->draw + $row->noresult,
                'form' => collect($row->recent_form ?? [])->map(fn (string $result): string => strtoupper(substr($result, 0, 1)))->values(),
                'points' => $row->points,
                'netRunRate' => sprintf('%+.3f', $row->net_run_rate),
            ])->values(),
            'teams' => $teams,
            'stats' => [],
            'news' => ArticleResource::collection(SeriesContent::news($league))->resolve(),
        ]]);
    }

    /**
     * The written background of the competition, when there is one, then what the match data says about this season.
     *
     * @param  array{first: CarbonInterface, last: CarbonInterface, count: int, status: string, group: string}|null  $schedule
     * @param  Collection<int, Standing>  $standings
     */
    private function overview(League $league, ?array $schedule, Collection $standings, int $teamCount): string
    {
        $paragraphs = array_filter([SeriesProfiles::about($league), $this->seasonSummary($league, $schedule, $standings, $teamCount)]);

        return implode("\n\n", $paragraphs);
    }

    /**
     * @param  array{first: CarbonInterface, last: CarbonInterface, count: int, status: string, group: string}|null  $schedule
     * @param  Collection<int, Standing>  $standings
     */
    private function seasonSummary(League $league, ?array $schedule, Collection $standings, int $teamCount): ?string
    {
        if ($schedule === null) {
            return null;
        }

        $played = Fixture::query()->where('league_id', $league->id)->finished()->count();
        $between = $teamCount > 1 ? " between {$teamCount} teams" : '';

        $sentences = [sprintf(
            'The latest season of the %s has %s%s and runs %s.',
            $league->name,
            $schedule['count'] === 1 ? '1 match' : number_format($schedule['count']).' matches',
            $between,
            LeagueSchedules::dateRange($schedule['first'], $schedule['last']),
        )];

        $sentences[] = match (true) {
            $played === 0 => 'No match has been played yet.',
            $played >= $schedule['count'] => 'All of them have been played.',
            default => number_format($played).' of them '.($played === 1 ? 'has' : 'have').' been played so far.',
        };

        $leader = $standings->first();

        if ($leader !== null && $leader->played > 0 && $leader->team !== null) {
            $sentences[] = sprintf(
                '%s top the points table with %d %s from %d %s.',
                $leader->team->name,
                $leader->points,
                Str::plural('point', $leader->points),
                $leader->played,
                Str::plural('match', $leader->played),
            );
        }

        return implode(' ', $sentences);
    }

    /**
     * The numbers shown on the Statistics tab.
     *
     * @param  array{first: CarbonInterface, last: CarbonInterface, count: int, status: string, group: string}|null  $schedule
     * @param  Collection<int, Standing>  $standings
     * @return array<int, array{label: string, value: string}>
     */
    private function facts(League $league, ?array $schedule, Collection $standings, int $teamCount): array
    {
        if ($schedule === null) {
            return [];
        }

        $fixtures = fn (): Builder => Fixture::query()->where('league_id', $league->id);
        $played = $fixtures()->finished()->count();

        $facts = [
            ['label' => 'Matches in the season', 'value' => number_format($schedule['count'])],
            ['label' => 'Matches played', 'value' => number_format($played)],
            ['label' => 'Matches to come', 'value' => number_format($schedule['count'] - $played)],
            ['label' => 'Teams', 'value' => number_format($teamCount)],
            ['label' => 'Venues', 'value' => number_format($fixtures()->whereNotNull('venue_id')->distinct()->count('venue_id'))],
            ['label' => 'First match', 'value' => $schedule['first']->setTimezone((string) config('sportmonks.display_timezone'))->format('j M Y')],
            ['label' => 'Last match', 'value' => $schedule['last']->setTimezone((string) config('sportmonks.display_timezone'))->format('j M Y')],
        ];

        $leader = $standings->first();

        if ($leader !== null && $leader->played > 0 && $leader->team !== null) {
            $facts[] = ['label' => 'Points table leader', 'value' => "{$leader->team->name} ({$leader->points} pts)"];
        }

        return array_values(array_filter($facts, fn (array $fact): bool => $fact['value'] !== '0' || $fact['label'] === 'Matches played'));
    }

    /**
     * Other competitions in the same menu group, so a reader can keep exploring.
     *
     * @return array<int, array{slug: string, name: string}>
     */
    private function related(League $league): array
    {
        $group = SeriesProfiles::group($league);

        return League::query()
            ->whereKeyNot($league->id)
            ->whereHas('fixtures')
            ->orderByDesc('is_featured')
            ->orderByRaw('sort_order is null')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->filter(fn (League $other): bool => SeriesProfiles::group($other) === $group)
            ->take(6)
            ->map(fn (League $other): array => ['slug' => $other->slug, 'name' => $other->name])
            ->values()
            ->all();
    }

    /**
     * The series page's Matches tab: those being played now, then the next ones, then the latest results.
     *
     * @return Collection<int, Fixture>
     */
    private function seriesMatches(League $league): Collection
    {
        $fixtures = fn (): Builder => Fixture::query()
            ->with(['league', 'localTeam', 'visitorTeam', 'venue'])
            ->where('league_id', $league->id);

        return $fixtures()->inPlay()->orderBy('starting_at')->get()
            ->concat($fixtures()->upcoming()->orderBy('starting_at')->limit(30)->get())
            ->concat($fixtures()->finished()->orderByDesc('starting_at')->limit(30)->get());
    }
}
