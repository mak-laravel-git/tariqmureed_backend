<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Advertisement;
use Illuminate\Http\JsonResponse;

class AdController extends Controller
{
    /**
     * The ad to show on every placement, keyed by placement. A placement with nothing running is left out.
     * When several ads share a placement the newest one wins.
     */
    public function __invoke(): JsonResponse
    {
        $ads = Advertisement::shownByPlacement()
            ->toBase()
            ->map(fn (Advertisement $ad): array => [
                'id' => $ad->id,
                'type' => $ad->type,
                'name' => $ad->name,
                'image' => $ad->image,
                'href' => $ad->link_url,
                'slot' => $ad->adsense_slot,
            ]);

        return response()->json(['data' => (object) $ads->all()]);
    }
}
