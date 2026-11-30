<?php

namespace App\Models;

use App\Support\EditorialTime;
use Database\Factories\TrafficPageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * How often one page of the website was opened on one day.
 */
class TrafficPage extends Model
{
    /** @use HasFactory<TrafficPageFactory> */
    use HasFactory;

    use MassPrunable;

    public $timestamps = false;

    protected $guarded = [];

    /**
     * @return Builder<TrafficPage>
     */
    public function prunable(): Builder
    {
        return static::query()->where('day', '<', now()->subDays(TrafficVisitor::KEEP_DAYS)->toDateString());
    }

    /**
     * Adds one view to today's row of the page ("today" in the newsroom's timezone).
     */
    public static function count(string $path): void
    {
        static::query()->upsert(
            [['day' => now(EditorialTime::timezone())->toDateString(), 'path' => $path, 'views' => 1]],
            ['day', 'path'],
            ['views' => DB::raw('views + 1')],
        );
    }
}
