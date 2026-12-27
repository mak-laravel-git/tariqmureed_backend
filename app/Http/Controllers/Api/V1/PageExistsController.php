<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Player;
use App\Models\Team;
use App\Models\Video;
use App\Models\Writer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class PageExistsController extends Controller
{
    /**
     * Whether the website has a match, player, team, series, writer or video page at this address. The website asks before it
     * starts such a page, so that a page that does not exist is answered with 404 instead of 200. Loads no detail.
     */
    public function __invoke(string $type, string $slug): JsonResponse
    {
        $exists = match ($type) {
            'matches' => Fixture::query(),
            'players' => Player::query()->openable(),
            'teams' => Team::query(),
            'series' => League::query(),
            'writers' => Writer::query()->where('status', 'Active'),
            'videos' => Video::query()->visible(),
            default => abort(404),
        };

        return response()->json(['data' => ['exists' => $this->has($exists, $slug)]]);
    }

    /**
     * @param  Builder<*>  $query
     */
    private function has(Builder $query, string $slug): bool
    {
        return $query->where('slug', $slug)->exists();
    }
}
