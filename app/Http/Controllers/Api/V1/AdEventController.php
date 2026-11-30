<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Advertisement;
use App\Models\AdvertisementStat;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class AdEventController extends Controller
{
    /**
     * The website reports that a running advertisement was seen or clicked. Anything else (a draft, an ended
     * campaign) is not counted.
     */
    public function __invoke(Request $request, int $id): Response
    {
        $data = $request->validate([
            'event' => ['required', Rule::in([AdvertisementStat::VIEW, AdvertisementStat::CLICK])],
        ]);

        AdvertisementStat::count(Advertisement::query()->running()->findOrFail($id), $data['event']);

        return response()->noContent();
    }
}
