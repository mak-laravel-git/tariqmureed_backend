<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\MatchState;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Fixture;
use App\Support\MatchPriority;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LiveCentreController extends Controller
{
    /**
     * The matches in play: those arranged for the home page's Live Match Center in their order, and the others as
     * the website orders them. A match that is over is on neither list.
     */
    public function index(): JsonResponse
    {
        $query = Fixture::query()->inPlay()->with(['league', 'localTeam', 'visitorTeam']);
        MatchPriority::orderLive($query);
        $live = $query->get()->keyBy('id');

        $arranged = collect(MatchPriority::chosen())->map(fn (int $id): ?Fixture => $live->get($id))->filter();

        $row = fn (Fixture $fixture): array => [
            'id' => (string) $fixture->id,
            'name' => ($fixture->localTeam?->name ?? 'TBC').' v '.($fixture->visitorTeam?->name ?? 'TBC'),
            'detail' => collect([$fixture->league?->name, $fixture->type])->filter()->implode(' · '),
            'status' => $fixture->status,
            'paused' => in_array($fixture->status, MatchState::BREAK_STATUSES, true),
            'international' => $fixture->league?->category === 'International',
        ];

        return response()->json(['data' => [
            'selected' => $arranged->map($row)->values(),
            'available' => $live->toBase()->except($arranged->pluck('id')->all())->map($row)->values(),
        ]]);
    }

    /**
     * Save the arrangement: the matches listed go first among the live ones, in that order.
     */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'matches' => ['present', 'array'],
            'matches.*' => ['integer', 'distinct', 'exists:fixtures,id'],
        ]);

        MatchPriority::save($data['matches']);

        ActivityLog::record($request->user(), 'updated', 'matches', 'Live Match Center order');

        return $this->index();
    }
}
