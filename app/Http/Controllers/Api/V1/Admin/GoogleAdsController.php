<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\AdSenseException;
use App\Http\Controllers\Concerns\ConnectsGoogleAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\SaveAdSenseClientRequest;
use App\Models\Advertisement;
use App\Models\AdvertisementStat;
use App\Models\Article;
use App\Models\TrafficVisitor;
use App\Services\AdSense\AdSenseClient;
use App\Services\AdSense\AdSenseOverview;
use App\Services\Google\GoogleClient;
use App\Support\AdPlacements;
use App\Support\AdSenseCredentials;
use App\Support\EditorialTime;
use App\Support\SiteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The admin "Google Ads" page: everything about advertising in one answer, and the connection to the AdSense account.
 */
class GoogleAdsController extends Controller
{
    use ConnectsGoogleAccount;

    /** The website's own figures cover this many days, today included. */
    private const DAYS = 30;

    public function __construct(private readonly AdSenseClient $client, private readonly AdSenseOverview $overview) {}

    /**
     * What runs on each ad place, the website's own figures, and what Google reports once the account is connected.
     * "refresh=1" asks Google again instead of using the reading of the last quarter of an hour.
     */
    public function show(Request $request): JsonResponse
    {
        $google = null;
        $googleError = null;

        if (AdSenseCredentials::isConnected()) {
            try {
                $google = $this->overview->get((string) SiteSettings::all()['adsenseClientId'], $request->boolean('refresh'));
            } catch (AdSenseException $exception) {
                $googleError = $exception->getMessage();
            }
        }

        return response()->json(['data' => [
            'connection' => $this->connection(),
            'google' => $google,
            'googleError' => $googleError,
            'website' => $this->website(),
        ]]);
    }

    public function credentials(SaveAdSenseClientRequest $request): JsonResponse
    {
        $this->saveGoogleClient($request);

        return response()->json(['data' => $this->connection()]);
    }

    private function googleClient(): GoogleClient
    {
        return $this->client;
    }

    private function googleCredentials(): string
    {
        return AdSenseCredentials::class;
    }

    private function googleName(): string
    {
        return 'Google AdSense';
    }

    private function callbackPath(): string
    {
        return '/admin/google-ads/callback';
    }

    private function forgetReadings(): void
    {
        $this->overview->forget();
    }

    /**
     * @return array<string, mixed>
     */
    private function website(): array
    {
        $from = now(EditorialTime::timezone())->startOfDay()->subDays(self::DAYS - 1)->toDateString();
        $placementOfAd = Advertisement::query()->pluck('placement', 'id');
        $figures = AdvertisementStat::query()
            ->where('day', '>=', $from)
            ->get()
            ->groupBy(fn (AdvertisementStat $row): string => (string) $placementOfAd->get($row->advertisement_id));
        $shown = Advertisement::shownByPlacement();
        $traffic = TrafficVisitor::query()
            ->where('day', '>=', $from)
            ->selectRaw('count(*) as visitors, coalesce(sum(views), 0) as views')
            ->toBase()
            ->first();

        return [
            'days' => self::DAYS,
            'placements' => array_map(function (array $placement) use ($shown, $figures): array {
                $ad = $shown->get($placement['key']);

                return [
                    ...$placement,
                    'ad' => $ad === null ? null : [
                        'id' => (string) $ad->id,
                        'name' => $ad->name,
                        'type' => $ad->type,
                        'slot' => $ad->type === Advertisement::TYPE_ADSENSE ? $ad->adsense_slot : null,
                    ],
                    'views' => (int) $figures->get($placement['key'])?->sum('impressions'),
                    'clicks' => (int) $figures->get($placement['key'])?->sum('clicks'),
                ];
            }, AdPlacements::options()),
            'traffic' => ['visitors' => (int) $traffic->visitors, 'views' => (int) $traffic->views],
            'content' => [
                'published' => Article::query()->visible()->count(),
                'publishedRecently' => Article::query()->visible()->where('published_at', '>=', now()->subDays(self::DAYS))->count(),
            ],
        ];
    }
}
