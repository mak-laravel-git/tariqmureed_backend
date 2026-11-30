<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\Advertisement;
use App\Models\AdvertisementStat;
use App\Support\AdPlacements;
use App\Support\EditorialTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * @extends ResourceController<Advertisement>
 */
class AdvertisementController extends ResourceController
{
    protected function model(): string
    {
        return Advertisement::class;
    }

    protected function subject(): string
    {
        return 'advertisement';
    }

    protected function searchColumns(): array
    {
        return ['name', 'placement', 'advertiser'];
    }

    /**
     * Where on the website an ad can be shown (the placement drop-down of the form).
     */
    public function placements(): JsonResponse
    {
        return response()->json(['data' => AdPlacements::options()]);
    }

    /**
     * Views and clicks of the advertisements over the last 7, 30 or 90 days: totals, one line per advertisement
     * (those running now and those with figures) and one entry per day. AdSense clicks happen inside Google's own
     * frame and are only reported by AdSense, so click figures cover image banners.
     */
    public function report(Request $request): JsonResponse
    {
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', Rule::in([7, 30, 90])]])['days'] ?? 30);
        $today = now(EditorialTime::timezone())->startOfDay();

        $rows = AdvertisementStat::query()
            ->where('day', '>=', $today->subDays($days - 1)->toDateString())
            ->get();
        $byAd = $rows->groupBy('advertisement_id');
        $byDay = $rows->groupBy(fn (AdvertisementStat $row): string => substr((string) $row->day, 0, 10));
        $running = Advertisement::query()->running()->pluck('id')->flip();

        $ads = Advertisement::query()->latest('id')->get()
            ->filter(fn (Advertisement $ad): bool => $running->has($ad->id) || $byAd->has($ad->id))
            ->map(function (Advertisement $ad) use ($byAd, $running): array {
                $views = (int) $byAd->get($ad->id)?->sum('impressions');
                $isImage = $ad->type === Advertisement::TYPE_IMAGE;
                $clicks = $isImage ? (int) $byAd->get($ad->id)?->sum('clicks') : null;

                return [
                    'id' => (string) $ad->id,
                    'title' => $ad->name,
                    'advertiser' => (string) $ad->advertiser,
                    'placement' => AdPlacements::label($ad->placement),
                    'adType' => $ad->type,
                    'running' => $running->has($ad->id),
                    'views' => $views,
                    'clicks' => $clicks,
                    'ctr' => $isImage ? $this->clickRate((int) $clicks, $views) : null,
                ];
            })
            ->sortByDesc('views')
            ->values();

        $images = $ads->where('adType', Advertisement::TYPE_IMAGE);

        return response()->json(['data' => [
            'days' => $days,
            'totals' => [
                'views' => (int) $ads->sum('views'),
                'clicks' => (int) $images->sum('clicks'),
                'ctr' => $this->clickRate((int) $images->sum('clicks'), (int) $images->sum('views')),
            ],
            'ads' => $ads,
            'daily' => collect(range($days - 1, 0))->map(function (int $ago) use ($today, $byDay): array {
                $date = $today->subDays($ago)->toDateString();

                return [
                    'date' => $date,
                    'views' => (int) $byDay->get($date)?->sum('impressions'),
                    'clicks' => (int) $byDay->get($date)?->sum('clicks'),
                ];
            }),
        ]]);
    }

    /** Clicks per hundred views with two decimals, or null before anything was seen. */
    private function clickRate(int $clicks, int $views): ?float
    {
        return $views > 0 ? round($clicks * 100 / $views, 2) : null;
    }

    protected function rules(Request $request): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'subtitle' => ['nullable', 'string', 'max:120'],
            'owner' => ['required', Rule::in(AdPlacements::keys())],
            'status' => ['required', Rule::in(['Active', 'Draft', 'Archived'])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'adType' => ['required', Rule::in([Advertisement::TYPE_IMAGE, Advertisement::TYPE_ADSENSE])],
            'image' => ['nullable', 'required_if:adType,'.Advertisement::TYPE_IMAGE, 'string', 'max:500'],
            'linkUrl' => ['nullable', 'url:http,https', 'max:500'],
            'adsenseSlot' => ['nullable', 'required_if:adType,'.Advertisement::TYPE_ADSENSE, 'regex:/^\d{6,20}$/'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after:startsAt'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'owner.in' => 'Choose where on the website the ad should appear.',
            'owner.required' => 'Choose where on the website the ad should appear.',
            'image.required_if' => 'Choose the banner image from the media library.',
            'adsenseSlot.required_if' => 'Enter the AdSense ad unit (slot) ID.',
            'adsenseSlot.regex' => 'The AdSense slot ID is a number of 6 to 20 digits.',
            'endsAt.after' => 'The end date must be after the start date.',
        ];
    }

    protected function save(Model $model, array $data): void
    {
        $isImage = $data['adType'] === Advertisement::TYPE_IMAGE;

        $model->fill([
            'name' => $data['title'],
            'placement' => $data['owner'],
            'advertiser' => $data['subtitle'] ?? null,
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
            'type' => $data['adType'],
            'image' => $isImage ? ($data['image'] ?? null) : null,
            'link_url' => $isImage && filled($data['linkUrl'] ?? null) ? $data['linkUrl'] : null,
            'adsense_slot' => $isImage ? null : ($data['adsenseSlot'] ?? null),
            'starts_at' => EditorialTime::toStored($data['startsAt'] ?? null),
            'ends_at' => EditorialTime::toStored($data['endsAt'] ?? null),
        ])->save();
    }

    protected function record(Model $model): array
    {
        return [
            'id' => (string) $model->id,
            'title' => $model->name,
            'subtitle' => (string) $model->advertiser,
            'owner' => AdPlacements::label($model->placement),
            'status' => $model->status,
            'updatedAt' => $model->updated_at->diffForHumans(),
            'notes' => $model->notes,
            'placement' => $model->placement,
            'adType' => $model->type,
            'image' => $model->image,
            'linkUrl' => $model->link_url,
            'adsenseSlot' => $model->adsense_slot,
            'startsAt' => EditorialTime::toInput($model->starts_at),
            'endsAt' => EditorialTime::toInput($model->ends_at),
        ];
    }
}
