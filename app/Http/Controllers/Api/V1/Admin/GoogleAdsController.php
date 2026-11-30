<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\AdSenseException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\ConnectAdSenseRequest;
use App\Http\Requests\Api\V1\Admin\SaveAdSenseClientRequest;
use App\Models\ActivityLog;
use App\Models\Advertisement;
use App\Models\AdvertisementStat;
use App\Models\Article;
use App\Models\TrafficVisitor;
use App\Services\AdSense\AdSenseClient;
use App\Services\AdSense\AdSenseOverview;
use App\Support\AdPlacements;
use App\Support\AdSenseCredentials;
use App\Support\EditorialTime;
use App\Support\SiteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The admin "Google Ads" page: everything about advertising in one answer, and the connection to the AdSense account.
 */
class GoogleAdsController extends Controller
{
    /** The website's own figures cover this many days, today included. */
    private const DAYS = 30;

    private const SIGN_IN_MINUTES = 10;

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
        AdSenseCredentials::saveClient($request->string('clientId')->trim()->toString(), $request->string('clientSecret')->trim()->toString());
        $this->forgetReadings();
        ActivityLog::record($request->user(), 'updated', 'settings', 'Google AdSense connection');

        return response()->json(['data' => $this->connection()]);
    }

    /**
     * The Google sign-in address to send the administrator to. Only the sign-in started here can finish.
     */
    public function authorization(Request $request): JsonResponse
    {
        $redirectUri = (string) $request->validate([
            'redirectUri' => ['required', 'string', 'max:255', 'url:http,https', 'ends_with:/admin/google-ads/callback'],
        ])['redirectUri'];

        if (! AdSenseCredentials::hasClient()) {
            throw ValidationException::withMessages(['redirectUri' => 'Save the client ID and client secret first.']);
        }

        $state = Str::random(40);
        Cache::put($this->signInKey($request), ['state' => $state, 'redirectUri' => $redirectUri], now()->addMinutes(self::SIGN_IN_MINUTES));

        return response()->json(['data' => ['url' => $this->client->signInUrl($redirectUri, $state)]]);
    }

    public function connect(ConnectAdSenseRequest $request): JsonResponse
    {
        $started = Cache::pull($this->signInKey($request));

        if (! is_array($started) || ! hash_equals($started['state'], $request->string('state')->toString())) {
            throw ValidationException::withMessages(['state' => 'This sign-in has expired or was not started here. Press Connect again.']);
        }

        try {
            $this->client->connect($request->string('code')->toString(), $started['redirectUri']);
        } catch (AdSenseException $exception) {
            throw ValidationException::withMessages(['code' => $exception->getMessage()]);
        }

        $this->overview->forget();
        ActivityLog::record($request->user(), 'connected', 'settings', 'Google AdSense account');

        return response()->json(['data' => $this->connection()]);
    }

    public function disconnect(Request $request): JsonResponse
    {
        AdSenseCredentials::disconnect();
        $this->forgetReadings();
        ActivityLog::record($request->user(), 'disconnected', 'settings', 'Google AdSense account');

        return response()->json(['data' => $this->connection()]);
    }

    private function forgetReadings(): void
    {
        $this->client->forgetAccessToken();
        $this->overview->forget();
    }

    private function signInKey(Request $request): string
    {
        return 'adsense:sign-in:'.$request->user()->getKey();
    }

    /**
     * @return array{clientId: string, hasClientSecret: bool, connected: bool, connectedAt: string|null}
     */
    private function connection(): array
    {
        return [
            'clientId' => AdSenseCredentials::clientId(),
            'hasClientSecret' => AdSenseCredentials::clientSecret() !== '',
            'connected' => AdSenseCredentials::isConnected(),
            'connectedAt' => AdSenseCredentials::connectedAt(),
        ];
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
