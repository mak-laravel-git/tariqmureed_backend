<?php

namespace App\Services\AdSense;

use App\Exceptions\AdSenseException;
use App\Services\Google\GoogleClient;
use App\Support\AdSenseCredentials;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Thin HTTP client for the AdSense Management API v2.
 *
 * @see https://developers.google.com/adsense/management/reference/rest
 */
class AdSenseClient extends GoogleClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/adsense.readonly';

    private const API_URL = 'https://adsense.googleapis.com/v2/';

    /**
     * GET a resource of the API, for example "accounts" or "accounts/pub-1/sites".
     *
     * @return array<string, mixed>
     *
     * @throws AdSenseException
     */
    public function get(string $path): array
    {
        return $this->ask(fn (PendingRequest $http): Response => $http->get(self::API_URL.$path));
    }

    protected function scope(): string
    {
        return self::SCOPE;
    }

    protected function product(): string
    {
        return 'AdSense';
    }

    protected function credentials(): string
    {
        return AdSenseCredentials::class;
    }

    protected function failure(string $message): AdSenseException
    {
        return new AdSenseException($message);
    }
}
