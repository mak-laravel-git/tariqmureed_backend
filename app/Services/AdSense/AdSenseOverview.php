<?php

namespace App\Services\AdSense;

use App\Exceptions\AdSenseException;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

/**
 * What Google says about the AdSense account, gathered for the admin "Google Ads" page: approval of the account and
 * its sites, alerts, policy problems, estimated earnings, payments and ad units.
 */
class AdSenseOverview
{
    private const CACHE_KEY = 'adsense:overview';

    private const CACHE_MINUTES = 15;

    private const METRICS = ['ESTIMATED_EARNINGS', 'PAGE_VIEWS', 'IMPRESSIONS', 'CLICKS', 'PAGE_VIEWS_RPM'];

    /** @var array<string, string> name in the answer => Google's date range */
    private const PERIODS = ['today' => 'TODAY', 'yesterday' => 'YESTERDAY', 'last7Days' => 'LAST_7_DAYS', 'thisMonth' => 'MONTH_TO_DATE'];

    /** @var array<int, string> parts Google would not answer during the current reading */
    private array $problems = [];

    public function __construct(private readonly AdSenseClient $client) {}

    /**
     * The latest reading, kept for a quarter of an hour so that opening the page does not ask Google every time.
     *
     * @param  string  $publisherId  The website's "ca-pub-…" ID, or empty when none is saved.
     * @return array<string, mixed>
     *
     * @throws AdSenseException when the account itself cannot be read
     */
    public function get(string $publisherId, bool $fresh = false): array
    {
        if ($fresh) {
            $this->forget();
        }

        $saved = Cache::get(self::CACHE_KEY);

        if (is_array($saved) && $saved['publisherId'] === $publisherId) {
            return $saved['overview'];
        }

        $overview = $this->read($publisherId);
        Cache::put(self::CACHE_KEY, ['publisherId' => $publisherId, 'overview' => $overview], now()->addMinutes(self::CACHE_MINUTES));

        return $overview;
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws AdSenseException
     */
    private function read(string $publisherId): array
    {
        $this->problems = [];
        $account = $this->account($publisherId);
        $name = (string) $account['name'];

        $month = $this->part('Daily earnings', fn (): array => $this->report($name, 'LAST_30_DAYS', byDay: true));
        $earnings = [];

        foreach (self::PERIODS as $period => $range) {
            $report = $this->part('Earnings', fn (): array => $this->report($name, $range));
            $earnings[$period] = $report === null ? null : $this->totals($report);
        }

        $earnings['last30Days'] = $month === null ? null : $this->totals($month);

        return [
            'fetchedAt' => now()->toIso8601String(),
            'account' => [
                'id' => str($name)->afterLast('/')->toString(),
                'name' => (string) ($account['displayName'] ?? ''),
                'state' => (string) ($account['state'] ?? 'STATE_UNSPECIFIED'),
                'timeZone' => (string) ($account['timeZone']['id'] ?? ''),
            ],
            'sites' => $this->part('Sites', fn (): array => $this->sites($name)),
            'alerts' => $this->part('Alerts', fn (): array => $this->alerts($name)),
            'policyIssues' => $this->part('Policy issues', fn (): array => $this->policyIssues($name)),
            'currency' => $month === null ? '' : $this->currency($month),
            'earnings' => $earnings,
            'daily' => $month === null ? [] : $this->days($month),
            'payments' => $this->part('Payments', fn (): array => $this->payments($name)),
            'adUnits' => $this->part('Ad units', fn (): array => $this->adUnits($name)),
            'problems' => array_values(array_unique($this->problems)),
        ];
    }

    /**
     * One part of the reading. A part Google refuses is left empty and noted, so the rest still shows.
     *
     * @param  Closure(): array<mixed>  $read
     * @return array<mixed>|null
     */
    private function part(string $label, Closure $read): ?array
    {
        try {
            return $read();
        } catch (AdSenseException $exception) {
            $this->problems[] = "{$label}: {$exception->getMessage()}";

            return null;
        }
    }

    /**
     * The AdSense account of this website. Another account's figures are never shown in its place.
     *
     * @return array<string, mixed>
     *
     * @throws AdSenseException
     */
    private function account(string $publisherId): array
    {
        $accounts = $this->client->get('accounts')['accounts'] ?? [];

        if ($accounts === []) {
            throw new AdSenseException('The connected Google account has no AdSense account. Connect the Google account that owns or manages it.');
        }

        if ($publisherId === '') {
            return $accounts[0];
        }

        $wanted = 'accounts/'.str($publisherId)->after('ca-');

        foreach ($accounts as $account) {
            if (($account['name'] ?? '') === $wanted) {
                return $account;
            }
        }

        throw new AdSenseException("The connected Google account cannot see the AdSense account of this website ({$publisherId}). Connect the Google account that can.");
    }

    /**
     * @return array<string, mixed>
     *
     * @throws AdSenseException
     */
    private function report(string $account, string $range, bool $byDay = false): array
    {
        // Google expects "metrics" repeated, which the usual array query string does not produce.
        $query = ["dateRange={$range}", ...array_map(fn (string $metric): string => "metrics={$metric}", self::METRICS)];

        if ($byDay) {
            $query[] = 'dimensions=DATE';
        }

        return $this->client->get("{$account}/reports:generate?".implode('&', $query));
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{earnings: float, pageViews: int, impressions: int, clicks: int, pageRpm: float}
     */
    private function totals(array $report): array
    {
        return $this->figures($this->values($report, $report['totals'] ?? []));
    }

    /**
     * One entry for every day of the report, including the days Google leaves out because nothing happened.
     *
     * @param  array<string, mixed>  $report
     * @return array<int, array<string, mixed>>
     */
    private function days(array $report): array
    {
        $byDate = [];

        foreach ($report['rows'] ?? [] as $row) {
            $values = $this->values($report, $row);
            $byDate[(string) ($values['DATE'] ?? '')] = $values;
        }

        $start = $this->date($report['startDate'] ?? null);
        $end = $this->date($report['endDate'] ?? null);

        if ($start === null || $end === null) {
            return [];
        }

        $days = [];

        for ($day = Date::parse($start); $day->toDateString() <= $end; $day = $day->addDay()) {
            $date = $day->toDateString();
            $days[] = ['date' => $date, ...$this->figures($byDate[$date] ?? [])];
        }

        return $days;
    }

    /**
     * A report row as column name => value; the columns are named by the report's headers.
     *
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $row
     * @return array<string, string|null>
     */
    private function values(array $report, array $row): array
    {
        $values = [];

        foreach ($report['headers'] ?? [] as $index => $header) {
            $values[(string) $header['name']] = $row['cells'][$index]['value'] ?? null;
        }

        return $values;
    }

    /**
     * @param  array<string, string|null>  $values
     * @return array{earnings: float, pageViews: int, impressions: int, clicks: int, pageRpm: float}
     */
    private function figures(array $values): array
    {
        return [
            'earnings' => (float) ($values['ESTIMATED_EARNINGS'] ?? 0),
            'pageViews' => (int) ($values['PAGE_VIEWS'] ?? 0),
            'impressions' => (int) ($values['IMPRESSIONS'] ?? 0),
            'clicks' => (int) ($values['CLICKS'] ?? 0),
            'pageRpm' => (float) ($values['PAGE_VIEWS_RPM'] ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function currency(array $report): string
    {
        foreach ($report['headers'] ?? [] as $header) {
            if (filled($header['currencyCode'] ?? null)) {
                return (string) $header['currencyCode'];
            }
        }

        return '';
    }

    /**
     * Google's {year, month, day} as "2026-11-30".
     *
     * @param  array<string, int>|null  $date
     */
    private function date(?array $date): ?string
    {
        return isset($date['year'], $date['month'], $date['day'])
            ? sprintf('%04d-%02d-%02d', $date['year'], $date['month'], $date['day'])
            : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     *
     * @throws AdSenseException
     */
    private function sites(string $account): array
    {
        return array_map(fn (array $site): array => [
            'domain' => (string) ($site['domain'] ?? ''),
            'state' => (string) ($site['state'] ?? 'STATE_UNSPECIFIED'),
            'autoAds' => (bool) ($site['autoAdsEnabled'] ?? false),
        ], $this->client->get("{$account}/sites")['sites'] ?? []);
    }

    /**
     * @return array<int, array<string, string>>
     *
     * @throws AdSenseException
     */
    private function alerts(string $account): array
    {
        return array_map(fn (array $alert): array => [
            'message' => (string) ($alert['message'] ?? ''),
            'severity' => (string) ($alert['severity'] ?? 'INFO'),
        ], $this->client->get("{$account}/alerts?languageCode=en")['alerts'] ?? []);
    }

    /**
     * @return array<int, array<string, mixed>>
     *
     * @throws AdSenseException
     */
    private function policyIssues(string $account): array
    {
        return array_map(fn (array $issue): array => [
            'where' => (string) ($issue['uri'] ?? $issue['siteSection'] ?? $issue['site'] ?? ''),
            'action' => (string) ($issue['action'] ?? ''),
            'topics' => array_values(array_filter(array_column($issue['policyTopics'] ?? [], 'topic'))),
        ], $this->client->get("{$account}/policyIssues")['policyIssues'] ?? []);
    }

    /**
     * The balance not yet paid and the newest payment. Google sends amounts already written with their currency.
     *
     * @return array{unpaid: string|null, last: array{amount: string, date: string}|null}
     *
     * @throws AdSenseException
     */
    private function payments(string $account): array
    {
        $payments = collect($this->client->get("{$account}/payments")['payments'] ?? []);
        $unpaid = $payments->first(fn (array $payment): bool => str_ends_with((string) ($payment['name'] ?? ''), '/payments/unpaid'));
        $last = $payments
            ->map(fn (array $payment): array => ['amount' => (string) ($payment['amount'] ?? ''), 'date' => $this->date($payment['date'] ?? null)])
            ->whereNotNull('date')
            ->sortByDesc('date')
            ->first();

        return ['unpaid' => $unpaid['amount'] ?? null, 'last' => $last];
    }

    /**
     * The ad units made in AdSense for websites. Their ID is the "slot" of an advertisement in the dashboard.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws AdSenseException
     */
    private function adUnits(string $account): array
    {
        $client = collect($this->client->get("{$account}/adclients")['adClients'] ?? [])->firstWhere('productCode', 'AFC');

        if ($client === null) {
            return [];
        }

        return array_map(fn (array $unit): array => [
            'id' => str((string) ($unit['name'] ?? ''))->afterLast('/')->toString(),
            'name' => (string) ($unit['displayName'] ?? ''),
            'active' => ($unit['state'] ?? '') === 'ACTIVE',
        ], $this->client->get("{$client['name']}/adunits")['adUnits'] ?? []);
    }
}
