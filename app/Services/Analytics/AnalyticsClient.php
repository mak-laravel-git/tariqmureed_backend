<?php

namespace App\Services\Analytics;

use App\Exceptions\AnalyticsException;
use App\Services\Google\GoogleClient;
use App\Support\AnalyticsCredentials;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Thin HTTP client for the Google Analytics Data API.
 *
 * @see https://developers.google.com/analytics/devguides/reporting/data/v1/rest
 */
class AnalyticsClient extends GoogleClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

    private const API_URL = 'https://analyticsdata.googleapis.com/v1beta/';

    /**
     * Run a report method of one property, for example "batchRunReports" or "runRealtimeReport".
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     *
     * @throws AnalyticsException
     */
    public function post(string $propertyId, string $method, array $body): array
    {
        return $this->ask(fn (PendingRequest $http): Response => $http->post(self::API_URL."properties/{$propertyId}:{$method}", $body));
    }

    protected function scope(): string
    {
        return self::SCOPE;
    }

    protected function product(): string
    {
        return 'Analytics';
    }

    protected function credentials(): string
    {
        return AnalyticsCredentials::class;
    }

    protected function failure(string $message): AnalyticsException
    {
        return new AnalyticsException($message);
    }
}
