<?php

namespace App\Support;

/**
 * What a browser's "user agent" line says about a visitor, in the few groups the analytics page shows.
 */
final class VisitorDevice
{
    /** Browsers in the order they have to be recognised: most also name Chrome or Safari. */
    private const BROWSERS = [
        'Facebook app' => '/FBAN|FBAV/',
        'Instagram app' => '/Instagram/',
        'Edge' => '/Edg(e|A|iOS)?\//',
        'Opera' => '/OPR\/|Opera/',
        'Samsung Internet' => '/SamsungBrowser/',
        'Firefox' => '/Firefox|FxiOS/',
        'Chrome' => '/Chrome|CriOS/',
        'Safari' => '/Safari/',
    ];

    /** Crawlers, link previews and scripts are not visitors. */
    public static function isAutomated(string $agent): bool
    {
        return trim($agent) === ''
            || preg_match('/bot\b|bot\/|crawl|spider|slurp|headless|preview|facebookexternalhit|lighthouse|^curl|^wget|python-requests/i', $agent) === 1;
    }

    /** "Mobile", "Tablet" or "Desktop". */
    public static function device(string $agent): string
    {
        // Android tablets are the Android browsers that do not call themselves mobile.
        if (preg_match('/iPad|Tablet/i', $agent) === 1 || (str_contains($agent, 'Android') && ! str_contains($agent, 'Mobi'))) {
            return 'Tablet';
        }

        return preg_match('/Mobi|iPhone|iPod/i', $agent) === 1 ? 'Mobile' : 'Desktop';
    }

    public static function browser(string $agent): string
    {
        foreach (self::BROWSERS as $name => $pattern) {
            if (preg_match($pattern, $agent) === 1) {
                return $name;
            }
        }

        return 'Other';
    }
}
