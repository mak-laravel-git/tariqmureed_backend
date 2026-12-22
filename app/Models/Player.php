<?php

namespace App\Models;

use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Player extends Model
{
    /** @use HasFactory<PlayerFactory> */
    use HasFactory;

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'career' => 'array',
            'details_synced_at' => 'datetime',
            'last_played_at' => 'datetime',
        ];
    }

    /**
     * Players with career figures. A player without any has nothing to show on a profile, so the website leaves them
     * out of its lists, squads and sitemap.
     *
     * @param  Builder<Player>  $query
     */
    public function scopeWithData(Builder $query): void
    {
        $query->whereNotNull('career')->whereJsonLength('career', '>', 0);
    }

    /**
     * Players whose profile may be opened: those with career figures, and those whose figures have not been fetched yet
     * (opening the profile fetches them). A player whose figures were fetched and came back empty is left out.
     *
     * @param  Builder<Player>  $query
     */
    public function scopeOpenable(Builder $query): void
    {
        $query->where(fn (Builder $inner) => $inner->withData()->orWhereNull('details_synced_at'));
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
