<?php

namespace App\Services\Analytics;

use App\Exceptions\AnalyticsException;
use App\Support\PageTitles;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

/**
 * What Google Analytics says about the website, gathered for the admin "Google Analytics" page: totals compared with
 * the period before, every day of the period, where visitors came from, what they read, where and on what, and who is
 * on the website now.
 */
class AnalyticsReport
{
    /** The periods that can be asked for, in days with today included. */
    public const PERIODS = [1, 7, 30, 90, 365];

    private const CACHE_MINUTES = 10;

    private const REALTIME_CACHE_SECONDS = 60;

    private const REALTIME_KEY = 'analytics:realtime';

    private const TOTAL_METRICS = ['activeUsers', 'newUsers', 'sessions', 'screenPageViews', 'engagementRate', 'userEngagementDuration', 'eventCount'];

    /** @var array<int, string> parts Google would not answer during the current reading */
    private array $problems = [];

    public function __construct(private readonly AnalyticsClient $client) {}

    /**
     * The report of a period, kept for ten minutes so that opening the page does not ask Google every time.
     *
     * @return array<string, mixed>
     *
     * @throws AnalyticsException when the property cannot be read
     */
    public function get(string $propertyId, int $days, bool $fresh = false): array
    {
        return $this->remember($this->key($days), $propertyId, now()->addMinutes(self::CACHE_MINUTES), $fresh, fn (): array => $this->read($propertyId, $days));
    }

    /**
     * Who was on the website in the last 30 minutes, at most a minute old.
     *
     * @return array<string, mixed>
     *
     * @throws AnalyticsException
     */
    public function realtime(string $propertyId, bool $fresh = false): array
    {
        return $this->remember(self::REALTIME_KEY, $propertyId, now()->addSeconds(self::REALTIME_CACHE_SECONDS), $fresh, fn (): array => $this->readRealtime($propertyId));
    }

    public function forget(): void
    {
        foreach (self::PERIODS as $days) {
            Cache::forget($this->key($days));
        }

        Cache::forget(self::REALTIME_KEY);
    }

    private function key(int $days): string
    {
        return "analytics:report:{$days}";
    }

    /**
     * @param  Closure(): array<string, mixed>  $read
     * @return array<string, mixed>
     */
    private function remember(string $key, string $propertyId, \DateTimeInterface $until, bool $fresh, Closure $read): array
    {
        $saved = $fresh ? null : Cache::get($key);

        if (is_array($saved) && $saved['propertyId'] === $propertyId) {
            return $saved['reading'];
        }

        $reading = $read();
        Cache::put($key, ['propertyId' => $propertyId, 'reading' => $reading], $until);

        return $reading;
    }

    /**
     * Google takes at most five reports in one question. The first question must be answered; a later one that Google
     * refuses leaves its parts empty and is noted.
     *
     * @return array<string, mixed>
     *
     * @throws AnalyticsException
     */
    private function read(string $propertyId, int $days): array
    {
        $this->problems = [];
        $period = ['startDate' => $this->daysAgo($days - 1), 'endDate' => 'today'];
        $before = ['startDate' => $this->daysAgo($days * 2 - 1), 'endDate' => $this->daysAgo($days)];

        $main = $this->batch($propertyId, [
            [
                'dateRanges' => [[...$period, 'name' => 'current'], [...$before, 'name' => 'previous']],
                'metrics' => $this->named(self::TOTAL_METRICS),
            ],
            [
                'dateRanges' => [$period],
                'dimensions' => $this->named(['date']),
                'metrics' => $this->named(['activeUsers', 'screenPageViews', 'sessions']),
                'limit' => 400,
            ],
            $this->top($period, 'sessionDefaultChannelGroup', ['sessions', 'activeUsers'], 10),
            $this->top($period, 'sessionSourceMedium', ['sessions', 'activeUsers'], 15),
            $this->top($period, 'pagePath', ['screenPageViews', 'activeUsers', 'userEngagementDuration'], 25),
        ]);

        $audience = $this->part('Audience', fn (): array => $this->batch($propertyId, [
            $this->top($period, 'country', ['activeUsers'], 10),
            $this->top($period, 'city', ['activeUsers'], 10),
            $this->top($period, 'deviceCategory', ['activeUsers'], 5),
            $this->top($period, 'browser', ['activeUsers'], 8),
            $this->top($period, 'operatingSystem', ['activeUsers'], 8),
        ]));

        $behaviour = $this->part('Events and entry pages', fn (): array => $this->batch($propertyId, [
            $this->top($period, 'eventName', ['eventCount', 'activeUsers'], 15),
            $this->top($period, 'landingPage', ['sessions', 'engagementRate'], 15),
        ]));

        [$totals, $daily, $channels, $sources, $pages] = $main;
        $timeZone = (string) ($totals['metadata']['timeZone'] ?? 'UTC');
        $byRange = collect($this->rows($totals))->keyBy('dateRange');

        return [
            'fetchedAt' => now()->toIso8601String(),
            'timeZone' => $timeZone,
            'totals' => $this->figures($byRange->get('current', [])),
            'previous' => $this->figures($byRange->get('previous', [])),
            'daily' => $this->days($daily, $days, $timeZone),
            'channels' => $this->visits($channels, 'sessionDefaultChannelGroup'),
            'sources' => $this->visits($sources, 'sessionSourceMedium'),
            'pages' => $this->pages($pages),
            'countries' => $audience === null ? null : $this->visitors($audience[0], 'country'),
            'cities' => $audience === null ? null : $this->visitors($audience[1], 'city'),
            'devices' => $audience === null ? null : $this->visitors($audience[2], 'deviceCategory'),
            'browsers' => $audience === null ? null : $this->visitors($audience[3], 'browser'),
            'systems' => $audience === null ? null : $this->visitors($audience[4], 'operatingSystem'),
            'events' => $behaviour === null ? null : array_map(fn (array $row): array => [
                'name' => $this->name($row, 'eventName'),
                'count' => (int) ($row['eventCount'] ?? 0),
                'visitors' => (int) ($row['activeUsers'] ?? 0),
            ], $this->rows($behaviour[0])),
            'landingPages' => $behaviour === null ? null : $this->landingPages($behaviour[1]),
            'problems' => $this->problems,
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws AnalyticsException
     */
    private function readRealtime(string $propertyId): array
    {
        $report = fn (array $body): array => $this->rows($this->client->post($propertyId, 'runRealtimeReport', [
            ...$body,
            'metrics' => $this->named(['activeUsers']),
        ]));
        $busiest = fn (string $dimension): array => array_map(fn (array $row): array => [
            'name' => $this->name($row, $dimension),
            'count' => (int) ($row['activeUsers'] ?? 0),
        ], $report([
            'dimensions' => $this->named([$dimension]),
            'orderBys' => [['metric' => ['metricName' => 'activeUsers'], 'desc' => true]],
            'limit' => 10,
        ]));

        return [
            'fetchedAt' => now()->toIso8601String(),
            'visitors' => (int) ($report([])[0]['activeUsers'] ?? 0),
            'pages' => $busiest('unifiedScreenName'),
            'countries' => $busiest('country'),
        ];
    }

    /**
     * Several reports in one question, answered in the order asked.
     *
     * @param  array<int, array<string, mixed>>  $requests
     * @return array<int, array<string, mixed>>
     *
     * @throws AnalyticsException
     */
    private function batch(string $propertyId, array $requests): array
    {
        $reports = $this->client->post($propertyId, 'batchRunReports', ['requests' => $requests])['reports'] ?? [];

        if (count($reports) !== count($requests)) {
            throw new AnalyticsException('Google Analytics gave an incomplete answer. Try again in a few minutes.');
        }

        return $reports;
    }

    /**
     * @param  Closure(): array<mixed>  $read
     * @return array<mixed>|null
     */
    private function part(string $label, Closure $read): ?array
    {
        try {
            return $read();
        } catch (AnalyticsException $exception) {
            $this->problems[] = "{$label}: {$exception->getMessage()}";

            return null;
        }
    }

    /**
     * A report of one detail, the largest of the first metric first.
     *
     * @param  array<string, string>  $period
     * @param  array<int, string>  $metrics
     * @return array<string, mixed>
     */
    private function top(array $period, string $dimension, array $metrics, int $limit): array
    {
        return [
            'dateRanges' => [$period],
            'dimensions' => $this->named([$dimension]),
            'metrics' => $this->named($metrics),
            'orderBys' => [['metric' => ['metricName' => $metrics[0]], 'desc' => true]],
            'limit' => $limit,
        ];
    }

    /**
     * @param  array<int, string>  $names
     * @return array<int, array{name: string}>
     */
    private function named(array $names): array
    {
        return array_map(fn (string $name): array => ['name' => $name], $names);
    }

    private function daysAgo(int $days): string
    {
        return $days === 0 ? 'today' : "{$days}daysAgo";
    }

    /**
     * The rows of a report as column name => value. With two date ranges Google adds a "dateRange" column.
     *
     * @param  array<string, mixed>  $report
     * @return array<int, array<string, string>>
     */
    private function rows(array $report): array
    {
        $columns = fn (string $headers, string $values, array $row): array => array_combine(
            array_column($report[$headers] ?? [], 'name'),
            array_column($row[$values] ?? [], 'value'),
        );

        return array_map(fn (array $row): array => [
            ...$columns('dimensionHeaders', 'dimensionValues', $row),
            ...$columns('metricHeaders', 'metricValues', $row),
        ], $report['rows'] ?? []);
    }

    /**
     * @param  array<string, string>  $row
     * @return array{visitors: int, newVisitors: int, visits: int, views: int, engagementRate: float, engagementSeconds: int, events: int}
     */
    private function figures(array $row): array
    {
        $visitors = (int) ($row['activeUsers'] ?? 0);

        return [
            'visitors' => $visitors,
            'newVisitors' => (int) ($row['newUsers'] ?? 0),
            'visits' => (int) ($row['sessions'] ?? 0),
            'views' => (int) ($row['screenPageViews'] ?? 0),
            'engagementRate' => (float) ($row['engagementRate'] ?? 0),
            // Time with the website in front, for each visitor, as Analytics shows it.
            'engagementSeconds' => $visitors > 0 ? (int) round((float) ($row['userEngagementDuration'] ?? 0) / $visitors) : 0,
            'events' => (int) ($row['eventCount'] ?? 0),
        ];
    }

    /**
     * One entry for every day of the period in the property's time zone, including days Google leaves out.
     *
     * @param  array<string, mixed>  $report
     * @return array<int, array{date: string, visitors: int, views: int, visits: int}>
     */
    private function days(array $report, int $days, string $timeZone): array
    {
        $byDate = collect($this->rows($report))->keyBy('date');
        $today = Date::now($timeZone)->startOfDay();

        return array_map(function (int $ago) use ($byDate, $today): array {
            $day = $today->subDays($ago);
            $row = $byDate->get($day->format('Ymd'), []);

            return [
                'date' => $day->format('Y-m-d'),
                'visitors' => (int) ($row['activeUsers'] ?? 0),
                'views' => (int) ($row['screenPageViews'] ?? 0),
                'visits' => (int) ($row['sessions'] ?? 0),
            ];
        }, range($days - 1, 0));
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<int, array{name: string, visits: int, visitors: int}>
     */
    private function visits(array $report, string $dimension): array
    {
        return array_map(fn (array $row): array => [
            'name' => $this->name($row, $dimension),
            'visits' => (int) ($row['sessions'] ?? 0),
            'visitors' => (int) ($row['activeUsers'] ?? 0),
        ], $this->rows($report));
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<int, array{name: string, count: int}>
     */
    private function visitors(array $report, string $dimension): array
    {
        return array_map(fn (array $row): array => [
            'name' => $this->name($row, $dimension),
            'count' => (int) ($row['activeUsers'] ?? 0),
        ], $this->rows($report));
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<int, array{path: string, title: string|null, views: int, visitors: int, seconds: int}>
     */
    private function pages(array $report): array
    {
        $rows = $this->rows($report);
        $titles = PageTitles::for(array_column($rows, 'pagePath'));

        return array_map(function (array $row) use ($titles): array {
            $path = (string) ($row['pagePath'] ?? '');
            $visitors = (int) ($row['activeUsers'] ?? 0);

            return [
                'path' => $path,
                'title' => $titles[$path] ?? null,
                'views' => (int) ($row['screenPageViews'] ?? 0),
                'visitors' => $visitors,
                'seconds' => $visitors > 0 ? (int) round((float) ($row['userEngagementDuration'] ?? 0) / $visitors) : 0,
            ];
        }, $rows);
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<int, array{path: string, title: string|null, visits: int, engagementRate: float}>
     */
    private function landingPages(array $report): array
    {
        $rows = $this->rows($report);
        $titles = PageTitles::for(array_column($rows, 'landingPage'));

        return array_map(function (array $row) use ($titles): array {
            $path = $this->name($row, 'landingPage');

            return [
                'path' => $path,
                'title' => $titles[$path] ?? null,
                'visits' => (int) ($row['sessions'] ?? 0),
                'engagementRate' => (float) ($row['engagementRate'] ?? 0),
            ];
        }, $rows);
    }

    /**
     * Google writes "(not set)", or nothing, where it does not know.
     *
     * @param  array<string, string>  $row
     */
    private function name(array $row, string $dimension): string
    {
        $name = (string) ($row[$dimension] ?? '');

        return in_array($name, ['', '(not set)'], true) ? 'Unknown' : $name;
    }
}
