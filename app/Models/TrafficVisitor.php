<?php

namespace App\Models;

use App\Support\EditorialTime;
use Database\Factories\TrafficVisitorFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One visitor of the website on one day. The visitor is known only by a code made from their address, browser and a
 * random key that is thrown away after the day, so it cannot be turned back into a person or joined across days.
 * No cookie is used and the IP address is not stored.
 */
class TrafficVisitor extends Model
{
    /** @use HasFactory<TrafficVisitorFactory> */
    use HasFactory;

    use MassPrunable;

    /** How long the analytics rows are kept. */
    public const KEEP_DAYS = 400;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * @return Builder<TrafficVisitor>
     */
    public function prunable(): Builder
    {
        return static::query()->where('day', '<', now()->subDays(self::KEEP_DAYS)->toDateString());
    }

    /**
     * The code a visitor is counted under today.
     */
    public static function code(string $day, string $address, string $agent): string
    {
        $key = "traffic-key:{$day}";
        Cache::add($key, Str::random(40), now()->addDays(2));

        return hash_hmac('sha256', "{$address}|{$agent}", (string) Cache::get($key));
    }

    /**
     * Counts one page view of a visitor. The device and where they came from are those of their first view that day.
     */
    public static function count(string $address, string $agent, string $device, string $browser, string $source): void
    {
        $day = now(EditorialTime::timezone())->toDateString();
        $seen = now()->toDateTimeString();

        // One statement, so two pages opened at the same moment are both counted.
        static::query()->upsert(
            [[
                'day' => $day,
                'visitor' => self::code($day, $address, $agent),
                'device' => $device,
                'browser' => $browser,
                'source' => $source,
                'views' => 1,
                'last_seen_at' => $seen,
            ]],
            ['day', 'visitor'],
            ['views' => DB::raw('views + 1'), 'last_seen_at' => $seen],
        );
    }
}
