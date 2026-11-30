<?php

namespace App\Services\AdSense;

use App\Exceptions\AdSenseException;
use App\Support\AdSenseCredentials;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Thin HTTP client for Google's sign-in and the AdSense Management API v2. It only ever asks to read.
 *
 * @see https://developers.google.com/adsense/management/reference/rest
 */
class AdSenseClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/adsense.readonly';

    private const SIGN_IN_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const API_URL = 'https://adsense.googleapis.com/v2/';

    private const ACCESS_TOKEN_KEY = 'adsense:access-token';

    private const TIMEOUT = 10;

    /**
     * Google's page where the owner of the AdSense account allows this website to read it.
     */
    public function signInUrl(string $redirectUri, string $state): string
    {
        return self::SIGN_IN_URL.'?'.http_build_query([
            'client_id' => AdSenseCredentials::clientId(),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => self::SCOPE,
            // "offline" with "consent" makes Google hand out a refresh token every time.
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    /**
     * Trade the code Google sent back for the refresh token that keeps the connection.
     *
     * @throws AdSenseException
     */
    public function connect(string $code, string $redirectUri): void
    {
        $response = $this->askForToken([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
        ]);

        $refreshToken = (string) $response->json('refresh_token');

        if ($refreshToken === '') {
            throw new AdSenseException('Google did not give a lasting sign-in. Remove this app from your Google account permissions, then connect again.');
        }

        // Google lets the person untick the AdSense permission on its sign-in page.
        if (! str_contains((string) $response->json('scope'), self::SCOPE)) {
            throw new AdSenseException('The permission to view AdSense data was not ticked. Connect again and allow it.');
        }

        AdSenseCredentials::connect($refreshToken);
        $this->forgetAccessToken();
    }

    /**
     * GET a resource of the API, for example "accounts" or "accounts/pub-1/sites".
     *
     * @return array<string, mixed>
     *
     * @throws AdSenseException
     */
    public function get(string $path): array
    {
        $token = $this->accessToken();

        try {
            $response = Http::withToken($token)->acceptJson()->timeout(self::TIMEOUT)->get(self::API_URL.$path);
        } catch (ConnectionException) {
            throw new AdSenseException('Google AdSense could not be reached. Try again in a few minutes.');
        }

        if ($response->status() === 401) {
            $this->forgetAccessToken();
        }

        if (! $response->successful()) {
            $reason = (string) $response->json('error.message');

            throw new AdSenseException($reason !== '' ? "Google answered: {$reason}" : "Google answered with error {$response->status()}.");
        }

        return (array) $response->json();
    }

    public function forgetAccessToken(): void
    {
        Cache::forget(self::ACCESS_TOKEN_KEY);
    }

    /**
     * @throws AdSenseException
     */
    private function accessToken(): string
    {
        $cached = Cache::get(self::ACCESS_TOKEN_KEY);

        if (is_string($cached)) {
            return Crypt::decryptString($cached);
        }

        $response = $this->askForToken([
            'grant_type' => 'refresh_token',
            'refresh_token' => AdSenseCredentials::refreshToken(),
        ]);

        $token = (string) $response->json('access_token');

        if ($token === '') {
            throw new AdSenseException('Google did not return an access token. Connect the account again.');
        }

        // Dropped a minute early, so a token never expires halfway through a request.
        Cache::put(self::ACCESS_TOKEN_KEY, Crypt::encryptString($token), max(60, (int) $response->json('expires_in', 3600) - 60));

        return $token;
    }

    /**
     * @param  array<string, string>  $grant
     *
     * @throws AdSenseException
     */
    private function askForToken(array $grant): Response
    {
        try {
            $response = Http::asForm()->acceptJson()->timeout(self::TIMEOUT)->post(self::TOKEN_URL, [
                'client_id' => AdSenseCredentials::clientId(),
                'client_secret' => AdSenseCredentials::clientSecret(),
                ...$grant,
            ]);
        } catch (ConnectionException) {
            throw new AdSenseException('Google sign-in could not be reached. Try again in a few minutes.');
        }

        if ($response->successful()) {
            return $response;
        }

        throw new AdSenseException(match ((string) $response->json('error')) {
            'invalid_client', 'unauthorized_client' => 'Google does not accept the client ID or client secret. Check both and save them again.',
            'invalid_grant' => 'Google no longer accepts this sign-in. Connect the account again.',
            'redirect_uri_mismatch' => 'The redirect address is not registered for this client ID. Add it in Google Cloud, then connect again.',
            default => 'Google refused the sign-in ('.($response->json('error_description') ?: $response->status()).').',
        });
    }
}
