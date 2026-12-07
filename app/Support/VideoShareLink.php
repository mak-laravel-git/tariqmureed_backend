<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Finds where a Facebook or TikTok short link leads. Only addresses of the short forms below are ever requested, so
 * the server cannot be sent to fetch anything else; a redirect is followed only within the same platform.
 */
final class VideoShareLink
{
    private const MAX_HOPS = 5;

    /** Short forms by platform, matched against "host/path". */
    private const SHORT = [
        'facebook.com' => '#^(?:fb\.watch/|(?:(?:www|m|web)\.)?facebook\.com/share/)[^/]#',
        'tiktok.com' => '#^(?:(?:vm|vt)\.tiktok\.com/|(?:(?:www|m)\.)?tiktok\.com/t/)[^/]#',
    ];

    public static function resolve(string $url): ?string
    {
        $platform = self::platform($url);

        if ($platform === null) {
            return null;
        }

        for ($hop = 0; $hop < self::MAX_HOPS; $hop++) {
            try {
                $response = Http::withOptions(['allow_redirects' => false])->timeout(8)->withUserAgent('Mozilla/5.0 (compatible; LinkPreview/1.0)')->get($url);
            } catch (ConnectionException) {
                return null;
            }

            $next = $response->redirect() ? self::unwrapLogin($response->header('Location')) : '';

            if (! self::belongsTo($next, $platform)) {
                return null;
            }

            if (self::platform($next) === null) {
                $path = (string) parse_url($next, PHP_URL_PATH);

                // A redirect to the login or home page says nothing about the video.
                return in_array(rtrim($path, '/'), ['', '/login', '/login.php'], true) ? null : $next;
            }

            $url = $next;
        }

        return null;
    }

    /** The platform of a short link, or null for any other address. */
    private static function platform(string $url): ?string
    {
        $parts = parse_url($url);

        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['port']) || isset($parts['user'])) {
            return null;
        }

        $address = strtolower($parts['host'] ?? '').($parts['path'] ?? '/');

        foreach (self::SHORT as $platform => $pattern) {
            if (preg_match($pattern, $address)) {
                return $platform;
            }
        }

        return null;
    }

    private static function belongsTo(string $url, string $platform): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return parse_url($url, PHP_URL_SCHEME) === 'https' && ($host === $platform || str_ends_with($host, '.'.$platform));
    }

    /** Facebook may answer with its login page, which carries the wanted address in "next". */
    private static function unwrapLogin(string $url): string
    {
        if (! str_starts_with((string) parse_url($url, PHP_URL_PATH), '/login')) {
            return $url;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return is_string($query['next'] ?? null) ? $query['next'] : $url;
    }
}
