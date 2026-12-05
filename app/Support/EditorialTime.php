<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/**
 * Admin publish / ad run dates.
 *
 * New clients send absolute ISO-8601 (UTC or with an offset) from the editor's browser local clock.
 * Legacy naive strings ("2026-11-23T11:30") are still read as the site editorial timezone (Asia/Dhaka).
 * Storage is always the application timezone (UTC). Analytics "today" still uses {@see timezone()}.
 */
final class EditorialTime
{
    public static function timezone(): string
    {
        return (string) config('sportmonks.display_timezone');
    }

    /**
     * A typed date converted for storage, or null when nothing was typed.
     */
    public static function toStored(?string $typed): ?CarbonInterface
    {
        if (! filled($typed)) {
            return null;
        }

        $appTimezone = (string) config('app.timezone');

        // Absolute ISO from the admin UI (Z or ±HH:MM) — do not re-interpret as Dhaka.
        if (preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i', $typed) === 1) {
            return Date::parse($typed)->setTimezone($appTimezone);
        }

        // Naive wall clock: older clients and tests — site editorial timezone.
        return Date::parse($typed, self::timezone())->setTimezone($appTimezone);
    }

    /**
     * A stored date as UTC ISO-8601 for the dashboard's local date-time inputs.
     */
    public static function toInput(?CarbonInterface $stored): ?string
    {
        return $stored?->clone()->utc()->toIso8601String();
    }
}
