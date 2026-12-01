<?php

namespace App\Http\Controllers\Concerns;

use App\Exceptions\GoogleException;
use App\Http\Requests\Api\V1\Admin\ConnectGoogleAccountRequest;
use App\Models\ActivityLog;
use App\Services\Google\GoogleClient;
use App\Support\GoogleCredentials;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The connection of a dashboard page to the owner's Google account: sign in, finish the sign-in and disconnect.
 */
trait ConnectsGoogleAccount
{
    abstract private function googleClient(): GoogleClient;

    /** @return class-string<GoogleCredentials> */
    abstract private function googleCredentials(): string;

    /** The product with "Google" before it, such as "Google AdSense". */
    abstract private function googleName(): string;

    /** The dashboard address Google sends the administrator back to. */
    abstract private function callbackPath(): string;

    /** Drop what was read with the previous connection. */
    abstract private function forgetReadings(): void;

    /**
     * The Google sign-in address to send the administrator to. Only the sign-in started here can finish.
     */
    public function authorization(Request $request): JsonResponse
    {
        $redirectUri = (string) $request->validate([
            'redirectUri' => ['required', 'string', 'max:255', 'url:http,https', "ends_with:{$this->callbackPath()}"],
        ])['redirectUri'];

        if (! $this->googleCredentials()::hasClient()) {
            throw ValidationException::withMessages(['redirectUri' => 'Save the client ID and client secret first.']);
        }

        $state = Str::random(40);
        Cache::put($this->signInKey($request), ['state' => $state, 'redirectUri' => $redirectUri], now()->addMinutes(10));

        return response()->json(['data' => ['url' => $this->googleClient()->signInUrl($redirectUri, $state)]]);
    }

    public function connect(ConnectGoogleAccountRequest $request): JsonResponse
    {
        $started = Cache::pull($this->signInKey($request));

        if (! is_array($started) || ! hash_equals($started['state'], $request->string('state')->toString())) {
            throw ValidationException::withMessages(['state' => 'This sign-in has expired or was not started here. Press Connect again.']);
        }

        try {
            $this->googleClient()->connect($request->string('code')->toString(), $started['redirectUri']);
        } catch (GoogleException $exception) {
            throw ValidationException::withMessages(['code' => $exception->getMessage()]);
        }

        $this->forgetReadings();
        ActivityLog::record($request->user(), 'connected', 'settings', "{$this->googleName()} account");

        return response()->json(['data' => $this->connection()]);
    }

    public function disconnect(Request $request): JsonResponse
    {
        $this->googleCredentials()::disconnect();
        $this->googleClient()->forgetAccessToken();
        $this->forgetReadings();
        ActivityLog::record($request->user(), 'disconnected', 'settings', "{$this->googleName()} account");

        return response()->json(['data' => $this->connection()]);
    }

    /** Keep a saved OAuth client, and drop everything read with the one before. */
    private function saveGoogleClient(Request $request): void
    {
        $this->googleCredentials()::saveClient($request->string('clientId')->trim()->toString(), $request->string('clientSecret')->trim()->toString());
        $this->googleClient()->forgetAccessToken();
        $this->forgetReadings();
        ActivityLog::record($request->user(), 'updated', 'settings', "{$this->googleName()} connection");
    }

    private function signInKey(Request $request): string
    {
        return Str::slug($this->googleName()).':sign-in:'.$request->user()->getKey();
    }

    /**
     * What the dashboard may know about the connection. The secret and the token never leave the API.
     *
     * @return array<string, mixed>
     */
    private function connection(): array
    {
        $credentials = $this->googleCredentials();

        return [
            'clientId' => $credentials::clientId(),
            'hasClientSecret' => $credentials::clientSecret() !== '',
            'connected' => $credentials::isConnected(),
            'connectedAt' => $credentials::connectedAt(),
            ...$this->connectionExtras(),
        ];
    }

    /** @return array<string, mixed> */
    private function connectionExtras(): array
    {
        return [];
    }
}
