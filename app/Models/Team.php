<?php

namespace App\Models;

use App\Support\TeamColors;
use Database\Factories\TeamFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    /** @use HasFactory<TeamFactory> */
    use HasFactory;

    /** A player with no match on record is only taken to be still playing up to this age. */
    public const OLDEST_ACTIVE_AGE = 38;

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'national_team' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Player, $this>
     */
    public function players(): HasMany
    {
        return $this->hasMany(Player::class);
    }

    /**
     * The logo from the data feed, or null when there is none. Placeholder sides (such as "TBC") come with the
     * bare image host and no file, which would show as a broken picture.
     */
    public function logo(): ?string
    {
        return is_string($this->image) && preg_match('#\.(png|jpe?g|gif|webp|svg)(\?.*)?$#i', $this->image) === 1 ? $this->image : null;
    }

    /**
     * Teams that appear in the synced fixtures.
     *
     * @param  Builder<Team>  $query
     */
    public function scopePlaying(Builder $query): void
    {
        $query->where(fn (Builder $inner) => $inner
            ->whereIn('id', Fixture::query()->select('local_team_id'))
            ->orWhereIn('id', Fixture::query()->select('visitor_team_id')));
    }

    /**
     * Teams whose page can list at least one current player: someone who played for them in the last two years, or
     * who is young enough to be still playing (the same two rules the team page uses for its squad).
     *
     * @param  Builder<Team>  $query
     */
    public function scopeWithCurrentPlayers(Builder $query): void
    {
        $query->whereHas('players', fn (Builder $players) => $players->withData()->where(fn (Builder $current) => $current
            ->where('last_played_at', '>=', now()->subYears(2))
            ->orWhereNull('date_of_birth')
            ->orWhere('date_of_birth', '>=', now()->subYears(self::OLDEST_ACTIVE_AGE))));
    }

    public function shortName(): string
    {
        return TeamColors::shortName($this->name, $this->code);
    }

    /**
     * @return array{from: string, to: string}
     */
    public function colors(): array
    {
        return TeamColors::for($this->name);
    }
}
