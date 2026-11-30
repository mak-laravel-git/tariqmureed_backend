<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\TrafficPage;
use App\Models\TrafficVisitor;
use App\Support\EditorialTime;
use App\Support\SeoPages;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AnalyticsController extends Controller
{
    /** Visitors seen this recently count as being on the website now. */
    private const ONLINE_MINUTES = 5;

    /**
     * Website traffic over today or the last 7, 30 or 90 days: totals (with those of the period before), visitors
     * on the site now, one entry per day, and the busiest pages, sources, devices and browsers. A visitor is counted
     * once on each day they come.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', Rule::in([1, 7, 30, 90])]])['days'] ?? 30);
        $today = now(EditorialTime::timezone())->startOfDay();
        $from = $today->subDays($days - 1);

        $perDay = TrafficVisitor::query()
            ->whereBetween('day', [$from->toDateString(), $today->toDateString()])
            ->selectRaw('day, count(*) as visitors, sum(views) as views')
            ->groupBy('day')
            ->toBase()
            ->get()
            ->keyBy(fn (object $row): string => substr((string) $row->day, 0, 10));

        return response()->json(['data' => [
            'days' => $days,
            'online' => TrafficVisitor::query()->where('last_seen_at', '>=', now()->subMinutes(self::ONLINE_MINUTES))->count(),
            'totals' => $this->totals($from, $today),
            'previous' => $this->totals($from->subDays($days), $from->subDay()),
            'daily' => collect(range($days - 1, 0))->map(function (int $ago) use ($today, $perDay): array {
                $date = $today->subDays($ago)->toDateString();

                return [
                    'date' => $date,
                    'visitors' => (int) ($perDay->get($date)->visitors ?? 0),
                    'views' => (int) ($perDay->get($date)->views ?? 0),
                ];
            }),
            'pages' => $this->pages($from, $today),
            'sources' => $this->visitorsBy('source', $from, $today),
            'devices' => $this->visitorsBy('device', $from, $today),
            'browsers' => $this->visitorsBy('browser', $from, $today),
        ]]);
    }

    /**
     * @return array{visitors: int, views: int}
     */
    private function totals(CarbonInterface $from, CarbonInterface $to): array
    {
        $row = TrafficVisitor::query()
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('count(*) as visitors, sum(views) as views')
            ->toBase()
            ->first();

        return ['visitors' => (int) ($row->visitors ?? 0), 'views' => (int) ($row->views ?? 0)];
    }

    /**
     * The twenty most opened pages, with the headline of a story or the name of a main page.
     *
     * @return array<int, array{path: string, title: ?string, views: int}>
     */
    private function pages(CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = TrafficPage::query()
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('path, sum(views) as total')
            ->groupBy('path')
            ->orderByDesc('total')
            ->orderBy('path')
            ->limit(20)
            ->toBase()
            ->get();

        $slugs = $rows->filter(fn (object $row): bool => Str::startsWith($row->path, '/news/'))
            ->map(fn (object $row): string => Str::after($row->path, '/news/'));
        $stories = Article::query()->whereIn('slug', $slugs)->pluck('title', 'slug');
        $mainPages = SeoPages::catalog();

        return $rows->map(fn (object $row): array => [
            'path' => $row->path,
            'title' => Str::startsWith($row->path, '/news/')
                ? $stories->get(Str::after($row->path, '/news/'))
                : ($mainPages[$row->path]['label'] ?? null),
            'views' => (int) $row->total,
        ])->all();
    }

    /**
     * Visitors grouped by one of their details, the largest group first.
     *
     * @return array<int, array{name: string, visitors: int}>
     */
    private function visitorsBy(string $column, CarbonInterface $from, CarbonInterface $to): array
    {
        return TrafficVisitor::query()
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("{$column} as name, count(*) as visitors")
            ->groupBy($column)
            ->orderByDesc('visitors')
            ->orderBy($column)
            ->limit(10)
            ->toBase()
            ->get()
            ->map(fn (object $row): array => ['name' => (string) $row->name, 'visitors' => (int) $row->visitors])
            ->all();
    }
}
