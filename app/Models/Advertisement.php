<?php

namespace App\Models;

use App\Support\AdPlacements;
use Database\Factories\AdvertisementFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An advertisement shown on one placement of the public website (an image banner or a Google AdSense unit).
 */
class Advertisement extends Model
{
    /** @use HasFactory<AdvertisementFactory> */
    use HasFactory;

    public const TYPE_IMAGE = 'image';

    public const TYPE_ADSENSE = 'adsense';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * The advertisement each place of the website shows now, keyed by placement: the newest running one that has
     * its banner image or AdSense slot. A place with nothing to show is left out.
     *
     * @return Collection<string, Advertisement>
     */
    public static function shownByPlacement(): Collection
    {
        return self::query()
            ->running()
            ->whereIn('placement', AdPlacements::keys())
            ->latest('id')
            ->get()
            ->unique('placement')
            ->filter(fn (self $ad): bool => $ad->type === self::TYPE_ADSENSE ? filled($ad->adsense_slot) : filled($ad->image))
            ->keyBy('placement');
    }

    /**
     * Ads that are switched on and inside their start and end dates right now.
     *
     * @param  Builder<Advertisement>  $query
     * @return Builder<Advertisement>
     */
    public function scopeRunning(Builder $query): Builder
    {
        return $query
            ->where('status', 'Active')
            ->where(fn ($inner) => $inner->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($inner) => $inner->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }
}
