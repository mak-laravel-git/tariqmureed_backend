<?php

namespace App\Services\Google;

use App\Exceptions\GoogleException;
use App\Support\GoogleCredentials;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Google's sign-in, shared by the clients that read one Google product each. They only ever ask to read.
 */
abstract class GoogleClient
{
    private const SIGN_IN_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const TIMEOUT = 15;

    /** The one permission asked for. */
    abstract protected function scope(): string;

    /** The product as the administrator knows it without "Google", such as "AdSense". */
    abstract protected function product(): string;

    /** @return class-string<GoogleCredentials> */
    abstract protected function credentials(): string;

    /** An exception of this product, carrying a message for the administrator. */
    abstract protected function failure(string $message): GoogleException;

    /**
     * Google's page where the owner allows this website to read their figures.
     */
    public function signInUrl(string $redirectUri, string $state): string
    {
        return self::SIGN_IN_URL.'?'.http_build_query([
            'client_id' => $this->credentials()::clientId(),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => $this->scope(),
            // "offline" with "consent" makes Google hand out a refresh token every time.
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    /**
     * Trade the code Google sent back for the refresh token that keeps the connection.
     *
     * @throws GoogleException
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
            throw $this->failure('Google did not give a lasting sign-in. Remove this app from your Google account permissions, then connect again.');
        }

        // Google lets the person untick the permission on its sign-in page.
        if (! str_contains((string) $response->json('scope'), $this->scope())) {
            throw $this->failure("The permission to view {$this->product()} data was not ticked. Connect again and allow it.");
        }

        $this->credentials()::connect($refreshToken);
        $this->forgetAccessToken();
    }

    public function forgetAccessToken(): void
    {
        Cache::forget($this->tokenKey());
    }

    /**
     * Make one signed-in request and return what Google answered.
     *
     * @param  Closure(PendingRequest): Response  $request
     * @return array<string, mixed>
     *
     * @throws GoogleException
     */
    protected function ask(Closure $request): array
    {
        $token = $this->accessToken();

        try {
            $response = $request(Http::withToken($token)->acceptJson()->timeout(self::TIMEOUT));
        } catch (ConnectionException) {
            throw $this->failure("Google {$this->product()} could not be reached. Try again in a few minutes.");
        }

        if ($response->status() === 401) {
            $this->forgetAccessToken();
        }

        if (! $response->successful()) {
            $reason = (string) $response->json('error.message');

            throw $this->failure($reason !== '' ? "Google answered: {$reason}" : "Google answered with error {$response->status()}.");
        }

        return (array) $response->json();
    }

    /**
     * @throws GoogleException
     */
    private function accessToken(): string
    {
        $cached = Cache::get($this->tokenKey());

        if (is_string($cached)) {
            return Crypt::decryptString($cached);
        }

        $response = $this->askForToken([
            'grant_type' => 'refresh_token',
            'refresh_token' => $this->credentials()::refreshToken(),
        ]);

        $token = (string) $response->json('access_token');

        if ($token === '') {
            throw $this->failure('Google did not return an access token. Connect the account again.');
        }

        // Dropped a minute early, so a token never expires halfway through a request.
        Cache::put($this->tokenKey(), Crypt::encryptString($token), max(60, (int) $response->json('expires_in', 3600) - 60));

        return $token;
    }

    /**
     * @param  array<string, string>  $grant
     *
     * @throws GoogleException
     */
    private function askForToken(array $grant): Response
    {
        try {
            $response = Http::asForm()->acceptJson()->timeout(self::TIMEOUT)->post(self::TOKEN_URL, [
                'client_id' => $this->credentials()::clientId(),
                'client_secret' => $this->credentials()::clientSecret(),
                ...$grant,
            ]);
        } catch (ConnectionException) {
            throw $this->failure('Google sign-in could not be reached. Try again in a few minutes.');
        }

        if ($response->successful()) {
            return $response;
        }

        throw $this->failure(match ((string) $response->json('error')) {
            'invalid_client', 'unauthorized_client' => 'Google does not accept the client ID or client secret. Check both and save them again.',
            'invalid_grant' => 'Google no longer accepts this sign-in. Connect the account again.',
            'redirect_uri_mismatch' => 'The redirect address is not registered for this client ID. Add it in Google Cloud, then connect again.',
            default => 'Google refused the sign-in ('.($response->json('error_description') ?: $response->status()).').',
        });
    }

    private function tokenKey(): string
    {
        return strtolower($this->product()).':access-token';
    }
}
