<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * SMTP / mail credentials for the admin "Email / SMTP" page. Stored in the `settings` table under `mail.*`
 * keys. The password is encrypted and never returned to the browser. Empty fields fall back to MAIL_* env.
 */
class MailSettings
{
    private const PREFIX = 'mail';

    /** @return list<string> */
    public static function keys(): array
    {
        return ['mailer', 'host', 'port', 'username', 'scheme', 'fromAddress', 'fromName'];
    }

    /**
     * Safe payload for the admin form: never includes the password.
     *
     * @return array{
     *   mailer: string,
     *   host: string,
     *   port: string,
     *   username: string,
     *   scheme: string,
     *   fromAddress: string,
     *   fromName: string,
     *   hasPassword: bool,
     *   isConfigured: bool,
     *   usingEnvFallback: bool
     * }
     */
    public static function forAdmin(): array
    {
        $resolved = static::resolved();

        return [
            'mailer' => static::stored('mailer') ?: $resolved['mailer'],
            'host' => static::stored('host') ?: $resolved['host'],
            'port' => static::stored('port') !== '' ? static::stored('port') : (string) $resolved['port'],
            'username' => static::stored('username') ?: $resolved['username'],
            'scheme' => static::stored('scheme') !== '' ? static::stored('scheme') : (string) ($resolved['scheme'] ?? ''),
            'fromAddress' => static::stored('fromAddress') ?: $resolved['fromAddress'],
            'fromName' => static::stored('fromName') ?: $resolved['fromName'],
            'hasPassword' => static::password() !== '',
            'isConfigured' => static::isConfigured(),
            'usingEnvFallback' => static::stored('host') === '' && filled(env('MAIL_HOST')),
        ];
    }

    /**
     * Values Laravel's mailer should use right now (DB wins over env when set).
     *
     * @return array{
     *   mailer: string,
     *   host: string,
     *   port: int,
     *   username: string|null,
     *   password: string|null,
     *   scheme: string|null,
     *   fromAddress: string,
     *   fromName: string
     * }
     */
    public static function resolved(): array
    {
        $mailer = static::pick('mailer', (string) env('MAIL_MAILER', 'log')) ?: 'log';
        $scheme = static::pick('scheme', (string) (env('MAIL_SCHEME') ?? ''));

        return [
            'mailer' => $mailer,
            'host' => static::pick('host', (string) env('MAIL_HOST', '127.0.0.1')),
            'port' => (int) (static::pick('port', (string) env('MAIL_PORT', '2525')) ?: 2525),
            'username' => static::nullable(static::pick('username', (string) (env('MAIL_USERNAME') ?? ''))),
            'password' => static::nullable(static::password() !== '' ? static::password() : (string) (env('MAIL_PASSWORD') ?? '')),
            'scheme' => static::nullable($scheme),
            'fromAddress' => static::pick('fromAddress', (string) env('MAIL_FROM_ADDRESS', 'hello@example.com')),
            'fromName' => static::pick('fromName', (string) env('MAIL_FROM_NAME', env('APP_NAME', 'TMN Sport'))),
        ];
    }

    public static function isConfigured(): bool
    {
        $c = static::resolved();

        if ($c['mailer'] === 'log' || $c['mailer'] === 'array') {
            return true;
        }

        return $c['mailer'] === 'smtp'
            && $c['host'] !== ''
            && $c['port'] > 0
            && $c['fromAddress'] !== '';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function update(array $input): void
    {
        foreach (static::keys() as $name) {
            if (! array_key_exists($name, $input)) {
                continue;
            }

            $value = $input[$name];
            static::write($name, is_string($value) || is_numeric($value) ? trim((string) $value) : '');
        }

        if (array_key_exists('password', $input)) {
            $password = is_string($input['password']) ? $input['password'] : '';

            if ($password !== '') {
                static::write('password', Crypt::encryptString($password));
            }
        }
    }

    private static function password(): string
    {
        $stored = static::stored('password');

        if ($stored === '') {
            return '';
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return '';
        }
    }

    private static function pick(string $name, string $fallback): string
    {
        $stored = static::stored($name);

        return $stored !== '' ? $stored : $fallback;
    }

    private static function stored(string $name): string
    {
        return (string) Setting::query()->where('key', static::key($name))->value('value');
    }

    private static function write(string $name, string $value): void
    {
        Setting::query()->updateOrCreate(['key' => static::key($name)], ['value' => $value]);
    }

    private static function key(string $name): string
    {
        return self::PREFIX.'.'.$name;
    }

    private static function nullable(string $value): ?string
    {
        return $value === '' ? null : $value;
    }
}
