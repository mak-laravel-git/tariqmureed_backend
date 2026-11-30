<?php

namespace App\Models;

use App\Support\EditorialTime;
use Database\Factories\AdvertisementStatFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * How often one advertisement was seen and clicked on one day. Only totals are kept: nothing about the visitor.
 */
class AdvertisementStat extends Model
{
    /** @use HasFactory<AdvertisementStatFactory> */
    use HasFactory;

    public const VIEW = 'view';

    public const CLICK = 'click';

    public $timestamps = false;

    protected $guarded = [];

    /**
     * @return BelongsTo<Advertisement, $this>
     */
    public function advertisement(): BelongsTo
    {
        return $this->belongsTo(Advertisement::class);
    }

    /**
     * Adds one view or click to today's row of the advertisement ("today" in the newsroom's timezone).
     */
    public static function count(Advertisement $advertisement, string $event): void
    {
        $column = $event === self::CLICK ? 'clicks' : 'impressions';

        // One statement, so two visitors arriving at the same moment are both counted.
        static::query()->upsert(
            [[
                'advertisement_id' => $advertisement->id,
                'day' => now(EditorialTime::timezone())->toDateString(),
                'impressions' => $column === 'impressions' ? 1 : 0,
                'clicks' => $column === 'clicks' ? 1 : 0,
            ]],
            ['advertisement_id', 'day'],
            [$column => DB::raw("{$column} + 1")],
        );
    }
}
