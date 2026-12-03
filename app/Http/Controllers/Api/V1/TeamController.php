<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\MatchResource;
use App\Http\Resources\Api\V1\TeamSummaryResource;
use App\Models\Fixture;
use App\Models\Player;
use App\Models\Team;
use App\Models\TeamRanking;
use App\Models\Venue;
use App\Support\HomeTeams;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class TeamController extends Controller
{
    /** Matches of a team in the home page's "Team Fixtures" section. */
    private const HOME_MATCHES = 30;

    /**
     * Teams that appear in the synced fixtures.
     */
    public function index(): AnonymousResourceCollection
    {
        return TeamSummaryResource::collection(Team::query()->playing()->orderBy('name')->get());
    }

    /**
     * The few teams of the home page's "Team Fixtures" section, chosen in the admin dashboard.
     */
    public function home(): AnonymousResourceCollection
    {
        return TeamSummaryResource::collection(HomeTeams::list());
    }

    /**
     * National and domestic sides grouped for the Teams page.
     */
    public function directory(): JsonResponse
    {
        $inPlay = Fixture::query()->inPlay()->get(['local_team_id', 'visitor_team_id'])
            ->flatMap(fn (Fixture $fixture): array => [$fixture->local_team_id, $fixture->visitor_team_id])
            ->unique();

        $items = Team::query()->playing()->orderBy('name')->get()->map(fn (Team $team): array => [
            'slug' => $team->slug,
            'name' => $team->name,
            'badge' => $team->shortName(),
            'colors' => $team->colors(),
            'image' => $team->logo(),
            'status' => $inPlay->contains($team->id) ? 'In progress' : 'Upcoming',
            'description' => $team->national_team ? 'International cricket team' : 'Domestic cricket team',
            'group' => $team->national_team ? 'international' : 'domestic',
        ]);

        return response()->json(['data' => [
            'groups' => [
                ['slug' => 'international', 'name' => 'International'],
                ['slug' => 'domestic', 'name' => 'Domestic'],
            ],
            'items' => $items,
        ]]);
    }

    public function show(string $slug): JsonResponse
    {
        $team = Team::query()->where('slug', $slug)->firstOrFail();
        $squad = $this->currentPlayers($team);

        return response()->json(['data' => [
            'slug' => $team->slug,
            'name' => $team->name,
            'badge' => $team->shortName(),
            'colors' => $team->colors(),
            'kind' => $team->national_team ? 'International team' : 'Domestic team',
            'membership' => $team->national_team ? 'National side' : 'Club side',
            'nickname' => $team->name,
            'image' => $team->logo(),
            'ranks' => [...$this->iccRanks($team), ...$this->record($team)],
            'playerRankings' => $this->playerRankings($squad),
            'players' => $squad->take(40)->map(fn (Player $player): array => [
                'slug' => $player->slug,
                'name' => $player->fullname,
                'role' => $player->position ?? 'Player',
                'image' => $player->image ?? '',
            ]),
        ]]);
    }

    public function fixtures(string $slug): JsonResponse
    {
        $team = Team::query()->where('slug', $slug)->firstOrFail();

        // The match being played or coming next leads; the newest results fill the rest of the list.
        $current = $this->currentAndComing($team)->limit(self::HOME_MATCHES)->get();
        $matches = $current->concat(
            $this->matchesOf($team)->finished()->orderByDesc('starting_at')->limit(self::HOME_MATCHES - $current->count())->get(),
        );

        return response()->json(['data' => [
            'team' => [
                ...(new TeamSummaryResource($team))->resolve(),
                'membership' => $team->national_team ? 'National side' : 'Club side',
                'captain' => $this->captainOf($team),
                // The data feed has no coaches or trophy lists, so these are left out rather than shown as blanks.
                'coach' => null,
                'homeGround' => $this->homeGroundOf($team),
                'titles' => null,
                'record' => $this->recordLine($team),
            ],
            'matches' => MatchResource::collection($matches),
        ]]);
    }

    /**
     * The captain named in the team's most recent line-up on record, or null when no line-up has been published.
     */
    private function captainOf(Team $team): ?string
    {
        $fixtures = Fixture::query()
            ->whereNotNull('lineup')
            ->where(fn (Builder $query) => $query->where('local_team_id', $team->id)->orWhere('visitor_team_id', $team->id))
            ->orderByDesc('starting_at')
            ->limit(10)
            ->get(['id', 'starting_at', 'lineup']);

        foreach ($fixtures as $fixture) {
            $captain = collect($fixture->lineup)->first(fn (array $player): bool => (int) data_get($player, 'lineup.team_id', 0) === $team->id
                && (bool) data_get($player, 'lineup.captain', false));

            if ($captain !== null && is_string($captain['fullname'] ?? null) && $captain['fullname'] !== '') {
                return $captain['fullname'];
            }
        }

        return null;
    }

    /**
     * The ground the team plays most often at: its home matches first, any match when it has none at home
     * (national sides often only appear as the visitor in the feed).
     */
    private function homeGroundOf(Team $team): ?string
    {
        $mostUsed = fn (Builder $query): ?int => $query
            ->whereNotNull('venue_id')
            ->selectRaw('venue_id, count(*) as total')
            ->groupBy('venue_id')
            ->orderByDesc('total')
            ->value('venue_id');

        $venueId = $mostUsed(Fixture::query()->where('local_team_id', $team->id))
            ?? $mostUsed(Fixture::query()->where('visitor_team_id', $team->id));

        return $venueId ? Venue::query()->find($venueId)?->name : null;
    }

    /**
     * "30 played · 18 won", counted from the team's finished matches; null until it has one.
     */
    private function recordLine(Team $team): ?string
    {
        $record = collect($this->record($team))->pluck('value', 'label');

        return $record->has('Matches played') ? $record['Matches played'].' played · '.($record['Won'] ?? '0').' won' : null;
    }

    /**
     * Everything the team has on record, for its "fixtures" page: matches being played or still to come (the
     * nearest first), and matches that are over (the newest first).
     */
    public function schedule(string $slug): JsonResponse
    {
        $team = Team::query()->where('slug', $slug)->firstOrFail();

        $upcoming = $this->currentAndComing($team)->limit(100)->get();

        $results = $this->matchesOf($team)
            ->finished()
            ->orderByDesc('starting_at')
            ->limit(50)
            ->get();

        return response()->json(['data' => [
            'team' => new TeamSummaryResource($team),
            'upcoming' => MatchResource::collection($upcoming),
            'results' => MatchResource::collection($results),
        ]]);
    }

    /**
     * @return Builder<Fixture>
     */
    private function matchesOf(Team $team): Builder
    {
        return Fixture::query()
            ->with(['league', 'localTeam', 'visitorTeam', 'venue'])
            ->where(fn (Builder $query) => $query->where('local_team_id', $team->id)->orWhere('visitor_team_id', $team->id));
    }

    /**
     * The team's matches being played or still to come, the nearest first.
     *
     * @return Builder<Fixture>
     */
    private function currentAndComing(Team $team): Builder
    {
        return $this->matchesOf($team)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->inPlay())
                // A match that should have started long ago and never did is left out.
                ->orWhere(fn (Builder $query) => $query->upcoming()->where('starting_at', '>=', now()->subHours(3))))
            ->orderBy('starting_at');
    }

    /**
     * The team's place in the official table, one entry per format (men's table first).
     *
     * @return array<int, array{label: string, value: string}>
     */
    private function iccRanks(Team $team): array
    {
        return TeamRanking::query()
            ->where('team_id', $team->id)
            ->where('position', '>', 0)
            ->get()
            ->sortBy([['gender', 'desc'], fn (TeamRanking $a, TeamRanking $b): int => array_search($a->format, array_keys(TeamRanking::FORMATS), true) <=> array_search($b->format, array_keys(TeamRanking::FORMATS), true)])
            ->map(fn (TeamRanking $row): array => [
                'label' => (TeamRanking::FORMATS[$row->format] ?? $row->format).($row->gender === 'women' ? " (women's)" : '').' ranking',
                'value' => '#'.$row->position,
            ])
            ->values()
            ->all();
    }

    /**
     * The players who make up the team today: those who played for it in the last two years, most recent first.
     * The feed's squads also list retired players, so a team with no match on record shows only those young enough
     * to be still playing.
     *
     * @return Collection<int, Player>
     */
    private function currentPlayers(Team $team): Collection
    {
        $recent = $team->players()
            ->where('last_played_at', '>=', now()->subYears(2))
            ->orderByDesc('last_played_at')
            ->orderBy('fullname')
            ->get();

        if ($recent->isNotEmpty()) {
            return $recent;
        }

        return $team->players()
            ->where(fn (Builder $query) => $query
                ->whereNull('date_of_birth')
                ->orWhere('date_of_birth', '>=', now()->subYears(Team::OLDEST_ACTIVE_AGE)))
            ->orderBy('fullname')
            ->get();
    }

    /**
     * The team's leading batters (by career runs) and bowlers (by career wickets) in each format, taken from the
     * career statistics stored for its players. Formats with no figures are left out.
     *
     * @param  Collection<int, Player>  $squad
     * @return array{formats: array<int, array{key: string, label: string}>, batting: array<string, array<int, array<string, mixed>>>, bowling: array<string, array<int, array<string, mixed>>>}
     */
    private function playerRankings(Collection $squad): array
    {
        $batting = [];
        $bowling = [];

        foreach ($squad->whereNotNull('career') as $player) {
            foreach (collect($player->career)->groupBy(fn (array $row): string => strtoupper((string) ($row['type'] ?? '')))->except('') as $format => $rows) {
                $innings = $rows->sum(fn (array $row): int => (int) data_get($row, 'batting.innings', 0));
                $notOuts = $rows->sum(fn (array $row): int => (int) data_get($row, 'batting.not_outs', 0));
                $runs = $rows->sum(fn (array $row): int => (int) data_get($row, 'batting.runs_scored', 0));
                $wickets = $rows->sum(fn (array $row): int => (int) data_get($row, 'bowling.wickets', 0));
                $conceded = $rows->sum(fn (array $row): int => (int) data_get($row, 'bowling.runs', 0));
                $person = ['slug' => $player->slug, 'name' => $player->fullname, 'image' => $player->image ?? '', 'role' => $player->position ?? 'Player'];

                if ($runs > 0) {
                    $batting[$format][] = $person + [
                        'matches' => $rows->sum(fn (array $row): int => (int) data_get($row, 'batting.matches', 0)),
                        'runs' => $runs,
                        'average' => $innings - $notOuts > 0 ? round($runs / ($innings - $notOuts), 2) : null,
                        'hundreds' => $rows->sum(fn (array $row): int => (int) data_get($row, 'batting.hundreds', 0)),
                        'highScore' => $rows->max(fn (array $row): int => (int) data_get($row, 'batting.highest_inning_score', 0)),
                    ];
                }

                if ($wickets > 0) {
                    $bowling[$format][] = $person + [
                        'matches' => $rows->sum(fn (array $row): int => (int) data_get($row, 'bowling.matches', 0)),
                        'wickets' => $wickets,
                        'average' => round($conceded / $wickets, 2),
                        'fiveWickets' => $rows->sum(fn (array $row): int => (int) data_get($row, 'bowling.five_wickets', 0)),
                    ];
                }
            }
        }

        $rank = fn (array $rows, string $by, bool $lowerIsBetter = false): array => collect($rows)
            ->sortBy([[$by, 'desc'], ['average', $lowerIsBetter ? 'asc' : 'desc']])
            ->take(10)
            ->values()
            ->map(fn (array $row, int $index): array => ['rank' => $index + 1] + $row)
            ->all();

        $formats = collect(array_keys($batting))->merge(array_keys($bowling))->unique()
            ->sortBy(fn (string $format): int => array_search($format, ['TEST', 'ODI', 'T20I', 'T20'], true) === false ? 99 : array_search($format, ['TEST', 'ODI', 'T20I', 'T20'], true))
            ->values();

        return [
            'formats' => $formats->map(fn (string $format): array => ['key' => $format, 'label' => TeamRanking::FORMATS[$format] ?? Str::headline(strtolower($format))])->all(),
            'batting' => collect($batting)->map(fn (array $rows): array => $rank($rows, 'runs'))->all(),
            'bowling' => collect($bowling)->map(fn (array $rows): array => $rank($rows, 'wickets', true))->all(),
        ];
    }

    /**
     * Matches played, won, lost and without a result, counted from the team's finished fixtures.
     * Empty until the team has a finished match on record.
     *
     * @return array<int, array{label: string, value: string}>
     */
    private function record(Team $team): array
    {
        $finished = Fixture::query()
            ->finished()
            ->where(fn (Builder $query) => $query->where('local_team_id', $team->id)->orWhere('visitor_team_id', $team->id));

        $played = (clone $finished)->count();

        if ($played === 0) {
            return [];
        }

        $won = (clone $finished)->where('winner_team_id', $team->id)->count();
        $noResult = (clone $finished)->whereNull('winner_team_id')->count();

        return [
            ['label' => 'Matches played', 'value' => (string) $played],
            ['label' => 'Won', 'value' => (string) $won],
            ['label' => 'Lost', 'value' => (string) max($played - $won - $noResult, 0)],
            ['label' => 'No result', 'value' => (string) $noResult],
        ];
    }
}
