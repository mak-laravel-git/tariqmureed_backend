<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Staff Employee IDs such as "TMN-0001": the prefix chosen in the admin dashboard and a number that only goes up.
 * The last number handed out is kept in the `settings` table, so it is never given again, even after the account
 * that had it is deleted.
 */
final class EmployeeId
{
    public const DEFAULT_PREFIX = 'TMN';

    private const PREFIX_KEY = 'staffIdPrefix';

    private const LAST_KEY = 'staffIdLast';

    public static function prefix(): string
    {
        return (string) (Setting::query()->where('key', self::PREFIX_KEY)->value('value') ?: self::DEFAULT_PREFIX);
    }

    /**
     * New IDs start with the new prefix; those already given keep theirs, and the numbering goes on.
     */
    public static function savePrefix(string $prefix): void
    {
        Setting::query()->updateOrCreate(['key' => self::PREFIX_KEY], ['value' => $prefix]);
    }

    /**
     * The ID the next account would get. Looking at it does not use it up.
     */
    public static function next(): string
    {
        return self::format((int) Setting::query()->where('key', self::LAST_KEY)->value('value') + 1);
    }

    /**
     * Uses up the next ID. Returns false when the given one is no longer next: someone else took it, or the prefix
     * changed. Call inside a database transaction, which keeps two accounts from claiming the same number.
     */
    public static function claim(string $id): bool
    {
        Setting::query()->firstOrCreate(['key' => self::LAST_KEY], ['value' => '0']);
        $last = Setting::query()->where('key', self::LAST_KEY)->lockForUpdate()->firstOrFail();
        $number = (int) $last->value + 1;

        if ($id !== self::format($number)) {
            return false;
        }

        $last->update(['value' => (string) $number]);

        return true;
    }

    private static function format(int $number): string
    {
        return self::prefix().'-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
