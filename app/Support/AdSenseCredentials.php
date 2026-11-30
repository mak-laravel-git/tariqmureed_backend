<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The Google sign-in used to read the AdSense account: the OAuth client of the Google Cloud project, and the
 * refresh token given when the account owner allows it. Kept in the `settings` table under keys that are not part
 * of the website settings, with the client secret and the token encrypted. Neither ever leaves the API.
 */
final class AdSenseCredentials
{
    private const CLIENT_ID = 'adsenseApi.clientId';

    private const CLIENT_SECRET = 'adsenseApi.clientSecret';

    private const REFRESH_TOKEN = 'adsenseApi.refreshToken';

    private const CONNECTED_AT = 'adsenseApi.connectedAt';

    public static function clientId(): string
    {
        return self::read(self::CLIENT_ID);
    }

    public static function clientSecret(): string
    {
        return self::decrypted(self::CLIENT_SECRET);
    }

    public static function refreshToken(): string
    {
        return self::decrypted(self::REFRESH_TOKEN);
    }

    public static function connectedAt(): ?string
    {
        return self::read(self::CONNECTED_AT) ?: null;
    }

    public static function hasClient(): bool
    {
        return self::clientId() !== '' && self::clientSecret() !== '';
    }

    public static function isConnected(): bool
    {
        return self::hasClient() && self::refreshToken() !== '';
    }

    /**
     * Save the OAuth client. A blank secret keeps the saved one. A sign-in belongs to the client it was made with,
     * so changing either value disconnects.
     */
    public static function saveClient(string $clientId, string $clientSecret): void
    {
        if ($clientId !== self::clientId() || ($clientSecret !== '' && $clientSecret !== self::clientSecret())) {
            self::disconnect();
        }

        self::write(self::CLIENT_ID, $clientId);

        if ($clientSecret !== '') {
            self::write(self::CLIENT_SECRET, Crypt::encryptString($clientSecret));
        }
    }

    public static function connect(string $refreshToken): void
    {
        self::write(self::REFRESH_TOKEN, Crypt::encryptString($refreshToken));
        self::write(self::CONNECTED_AT, now()->toIso8601String());
    }

    public static function disconnect(): void
    {
        Setting::query()->whereIn('key', [self::REFRESH_TOKEN, self::CONNECTED_AT])->delete();
    }

    private static function read(string $key): string
    {
        return (string) Setting::query()->where('key', $key)->value('value');
    }

    /** Empty when nothing is saved, or when it was encrypted with another application key. */
    private static function decrypted(string $key): string
    {
        $stored = self::read($key);

        if ($stored === '') {
            return '';
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return '';
        }
    }

    private static function write(string $key, string $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
