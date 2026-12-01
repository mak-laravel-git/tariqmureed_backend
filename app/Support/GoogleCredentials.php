<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * A Google sign-in used to read one of the owner's Google products: the OAuth client of the Google Cloud project, and
 * the refresh token given when the owner allows it. Kept in the `settings` table under keys that are not part of the
 * website settings, with the client secret and the token encrypted. Neither ever leaves the API.
 */
abstract class GoogleCredentials
{
    /** The start of the settings keys, different for every product. */
    protected const PREFIX = '';

    public static function clientId(): string
    {
        return static::read('clientId');
    }

    public static function clientSecret(): string
    {
        return static::decrypted('clientSecret');
    }

    public static function refreshToken(): string
    {
        return static::decrypted('refreshToken');
    }

    public static function connectedAt(): ?string
    {
        return static::read('connectedAt') ?: null;
    }

    public static function hasClient(): bool
    {
        return static::clientId() !== '' && static::clientSecret() !== '';
    }

    public static function isConnected(): bool
    {
        return static::hasClient() && static::refreshToken() !== '';
    }

    /**
     * Save the OAuth client. A blank secret keeps the saved one. A sign-in belongs to the client it was made with,
     * so changing either value disconnects.
     */
    public static function saveClient(string $clientId, string $clientSecret): void
    {
        if ($clientId !== static::clientId() || ($clientSecret !== '' && $clientSecret !== static::clientSecret())) {
            static::disconnect();
        }

        static::write('clientId', $clientId);

        if ($clientSecret !== '') {
            static::write('clientSecret', Crypt::encryptString($clientSecret));
        }
    }

    public static function connect(string $refreshToken): void
    {
        static::write('refreshToken', Crypt::encryptString($refreshToken));
        static::write('connectedAt', now()->toIso8601String());
    }

    public static function disconnect(): void
    {
        Setting::query()->whereIn('key', [static::key('refreshToken'), static::key('connectedAt')])->delete();
    }

    protected static function read(string $name): string
    {
        return (string) Setting::query()->where('key', static::key($name))->value('value');
    }

    protected static function write(string $name, string $value): void
    {
        Setting::query()->updateOrCreate(['key' => static::key($name)], ['value' => $value]);
    }

    /** Empty when nothing is saved, or when it was encrypted with another application key. */
    private static function decrypted(string $name): string
    {
        $stored = static::read($name);

        if ($stored === '') {
            return '';
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return '';
        }
    }

    private static function key(string $name): string
    {
        return static::PREFIX.'.'.$name;
    }
}
