<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\AnalyticsException;
use App\Http\Controllers\Concerns\ConnectsGoogleAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\SaveAnalyticsClientRequest;
use App\Services\Analytics\AnalyticsClient;
use App\Services\Analytics\AnalyticsReport;
use App\Services\Google\GoogleClient;
use App\Support\AnalyticsCredentials;
use App\Support\SiteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The admin "Google Analytics" page: what Analytics reports about the website, and the connection that reads it.
 */
class GoogleAnalyticsController extends Controller
{
    use ConnectsGoogleAccount;

    public function __construct(private readonly AnalyticsClient $client, private readonly AnalyticsReport $report) {}

    /**
     * The figures of today or the last 7, 30, 90 or 365 days, and who is on the website now. "refresh=1" asks Google
     * again instead of using the last reading. Nothing is asked until an account and a property are saved.
     */
    public function show(Request $request): JsonResponse
    {
        $input = $request->validate([
            'days' => ['nullable', 'integer', Rule::in(AnalyticsReport::PERIODS)],
            'refresh' => ['nullable', 'boolean'],
        ]);
        $days = (int) ($input['days'] ?? 30);
        $propertyId = AnalyticsCredentials::propertyId();
        $report = null;
        $realtime = null;
        $error = null;

        if (AnalyticsCredentials::isConnected() && $propertyId !== '') {
            try {
                $report = $this->report->get($propertyId, $days, $request->boolean('refresh'));
                $realtime = $this->report->realtime($propertyId, $request->boolean('refresh'));
            } catch (AnalyticsException $exception) {
                $error = $exception->getMessage();
            }
        }

        return response()->json(['data' => [
            'connection' => $this->connection(),
            'measurementId' => (string) SiteSettings::all()['gaMeasurementId'],
            'days' => $days,
            'report' => $report,
            'realtime' => $realtime,
            'error' => $error,
        ]]);
    }

    public function credentials(SaveAnalyticsClientRequest $request): JsonResponse
    {
        AnalyticsCredentials::saveProperty($request->string('propertyId')->toString());
        $this->saveGoogleClient($request);

        return response()->json(['data' => $this->connection()]);
    }

    private function googleClient(): GoogleClient
    {
        return $this->client;
    }

    private function googleCredentials(): string
    {
        return AnalyticsCredentials::class;
    }

    private function googleName(): string
    {
        return 'Google Analytics';
    }

    private function callbackPath(): string
    {
        return '/admin/google-analytics/callback';
    }

    private function forgetReadings(): void
    {
        $this->report->forget();
    }

    /** @return array{propertyId: string} */
    private function connectionExtras(): array
    {
        return ['propertyId' => AnalyticsCredentials::propertyId()];
    }
}
