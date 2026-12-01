<?php

use App\Enums\RoleEnum;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\Setting;
use App\Models\User;
use App\Services\Analytics\AnalyticsClient;
use App\Support\AdSenseCredentials;
use App\Support\AnalyticsCredentials;
use App\Support\SiteSettings;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

const ANALYTICS_CLIENT = '123456789012-xyz789.apps.googleusercontent.com';

const ANALYTICS_CALLBACK = 'https://tmnsport.com/admin/google-analytics/callback';

const ANALYTICS_API = 'analyticsdata.googleapis.com/v1beta/properties/563110537';

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Http::preventStrayRequests();
});

function signInForAnalytics(RoleEnum $role = RoleEnum::ADMIN): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);
    Sanctum::actingAs($user);

    return $user;
}

function connectedAnalytics(): void
{
    AnalyticsCredentials::saveClient(ANALYTICS_CLIENT, 'the-client-secret');
    AnalyticsCredentials::saveProperty('563110537');
    AnalyticsCredentials::connect('the-refresh-token');
}

/**
 * One report as the Analytics Data API words it. Each row lists the dimension values, then the metric values.
 *
 * @param  array<int, string>  $dimensions
 * @param  array<int, string>  $metrics
 * @param  array<int, array<int, string|int|float>>  $rows
 * @return array<string, mixed>
 */
function analyticsTable(array $dimensions, array $metrics, array $rows): array
{
    $named = fn (array $names): array => array_map(fn (string $name): array => ['name' => $name], $names);
    $valued = fn (array $values): array => array_map(fn (string|int|float $value): array => ['value' => (string) $value], $values);

    return [
        'dimensionHeaders' => $named($dimensions),
        'metricHeaders' => $named($metrics),
        'rows' => array_map(fn (array $row): array => [
            'dimensionValues' => $valued(array_slice($row, 0, count($dimensions))),
            'metricValues' => $valued(array_slice($row, count($dimensions))),
        ], $rows),
        'metadata' => ['timeZone' => 'America/Los_Angeles'],
    ];
}

/**
 * Google's answers for a property with a little traffic. Each report asked for is answered by its first dimension.
 *
 * @param  string|null  $refused  First dimension of a question Google refuses.
 * @param  array<string, mixed>  $overrides  URL pattern => response, in place of the usual answer.
 */
function fakeAnalytics(?string $refused = null, array $overrides = []): void
{
    $totals = ['activeUsers', 'newUsers', 'sessions', 'screenPageViews', 'engagementRate', 'userEngagementDuration', 'eventCount'];
    $reports = fn (): array => [
        'totals' => analyticsTable(['dateRange'], $totals, [
            ['current', 120, 90, 150, 400, 0.625, 3600, 900],
            ['previous', 80, 70, 100, 200, 0.5, 800, 300],
        ]),
        'date' => analyticsTable(['date'], ['activeUsers', 'screenPageViews', 'sessions'], [['20261129', 40, 130, 50], ['20261201', 15, 31, 18]]),
        'sessionDefaultChannelGroup' => analyticsTable(['sessionDefaultChannelGroup'], ['sessions', 'activeUsers'], [['Organic Search', 90, 75]]),
        'sessionSourceMedium' => analyticsTable(['sessionSourceMedium'], ['sessions', 'activeUsers'], [['google / organic', 90, 75]]),
        'pagePath' => analyticsTable(['pagePath'], ['screenPageViews', 'activeUsers', 'userEngagementDuration'], [
            ['/news/big-win', 200, 80, 2000],
            ['/schedule', 60, 30, 90],
            ['/old-address', 5, 0, 0],
        ]),
        'country' => analyticsTable(['country'], ['activeUsers'], [['United States', 70]]),
        'city' => analyticsTable(['city'], ['activeUsers'], [['(not set)', 12]]),
        'deviceCategory' => analyticsTable(['deviceCategory'], ['activeUsers'], [['mobile', 80]]),
        'browser' => analyticsTable(['browser'], ['activeUsers'], [['Chrome', 66]]),
        'operatingSystem' => analyticsTable(['operatingSystem'], ['activeUsers'], [['Android', 55]]),
        'eventName' => analyticsTable(['eventName'], ['eventCount', 'activeUsers'], [['page_view', 400, 120]]),
        'landingPage' => analyticsTable(['landingPage'], ['sessions', 'engagementRate'], [['/news/big-win', 70, 0.7]]),
    ];

    Http::fake(array_merge([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'the-access-token', 'expires_in' => 3599]),
        ANALYTICS_API.':batchRunReports' => function (Request $request) use ($reports, $refused) {
            $asked = array_map(fn (array $one): string => $one['dimensions'][0]['name'] ?? 'totals', $request['requests']);

            if (in_array($refused, $asked, true)) {
                return Http::response(['error' => ['message' => 'Not allowed.']], 403);
            }

            return Http::response(['reports' => array_map(fn (string $dimension): array => $reports()[$dimension], $asked)]);
        },
        ANALYTICS_API.':runRealtimeReport' => fn (Request $request) => Http::response(match ($request['dimensions'][0]['name'] ?? null) {
            'unifiedScreenName' => analyticsTable(['unifiedScreenName'], ['activeUsers'], [['Live Cricket Scores', 4]]),
            'country' => analyticsTable(['country'], ['activeUsers'], [['United States', 5]]),
            default => analyticsTable([], ['activeUsers'], [[7]]),
        }),
    ], $overrides));
}

it('asks Google nothing before an account is connected', function () {
    signInForAnalytics();
    SiteSettings::update(['gaMeasurementId' => 'G-JHZKQFGD11']);

    $this->getJson('/api/v1/admin/google-analytics')
        ->assertOk()
        ->assertJsonPath('data.connection', ['clientId' => '', 'hasClientSecret' => false, 'connected' => false, 'connectedAt' => null, 'propertyId' => ''])
        ->assertJsonPath('data.measurementId', 'G-JHZKQFGD11')
        ->assertJsonPath('data.days', 30)
        ->assertJsonPath('data.report', null)
        ->assertJsonPath('data.realtime', null)
        ->assertJsonPath('data.error', null);

    Http::assertNothingSent();
});

it('reports the period with the one before it, every day of it, and who is there now', function () {
    $this->travelTo('2026-12-01 20:00:00');
    signInForAnalytics();
    connectedAnalytics();
    fakeAnalytics();
    Article::factory()->create(['slug' => 'big-win', 'title' => 'A big win']);

    $data = $this->getJson('/api/v1/admin/google-analytics?days=7')->assertOk()->json('data');
    $report = $data['report'];

    expect($report['timeZone'])->toBe('America/Los_Angeles')
        ->and($report['totals'])->toBe(['visitors' => 120, 'newVisitors' => 90, 'visits' => 150, 'views' => 400, 'engagementRate' => 0.625, 'engagementSeconds' => 30, 'events' => 900])
        ->and($report['previous'])->toMatchArray(['visitors' => 80, 'views' => 200, 'engagementSeconds' => 10])
        ->and(array_column($report['daily'], 'date'))->toBe(['2026-11-25', '2026-11-26', '2026-11-27', '2026-11-28', '2026-11-29', '2026-11-30', '2026-12-01'])
        ->and(array_column($report['daily'], 'views'))->toBe([0, 0, 0, 0, 130, 0, 31])
        ->and($report['channels'])->toBe([['name' => 'Organic Search', 'visits' => 90, 'visitors' => 75]])
        ->and($report['sources'])->toBe([['name' => 'google / organic', 'visits' => 90, 'visitors' => 75]])
        ->and($report['pages'])->toBe([
            ['path' => '/news/big-win', 'title' => 'A big win', 'views' => 200, 'visitors' => 80, 'seconds' => 25],
            ['path' => '/schedule', 'title' => 'Match Schedule', 'views' => 60, 'visitors' => 30, 'seconds' => 3],
            ['path' => '/old-address', 'title' => null, 'views' => 5, 'visitors' => 0, 'seconds' => 0],
        ])
        ->and($report['countries'])->toBe([['name' => 'United States', 'count' => 70]])
        ->and($report['cities'])->toBe([['name' => 'Unknown', 'count' => 12]])
        ->and($report['devices'])->toBe([['name' => 'mobile', 'count' => 80]])
        ->and($report['browsers'])->toBe([['name' => 'Chrome', 'count' => 66]])
        ->and($report['systems'])->toBe([['name' => 'Android', 'count' => 55]])
        ->and($report['events'])->toBe([['name' => 'page_view', 'count' => 400, 'visitors' => 120]])
        ->and($report['landingPages'])->toBe([['path' => '/news/big-win', 'title' => 'A big win', 'visits' => 70, 'engagementRate' => 0.7]])
        ->and($report['problems'])->toBe([])
        ->and($data['realtime'])->toMatchArray([
            'visitors' => 7,
            'pages' => [['name' => 'Live Cricket Scores', 'count' => 4]],
            'countries' => [['name' => 'United States', 'count' => 5]],
        ])
        ->and($data['error'])->toBeNull();
});

it('asks for the chosen period and the one just before it', function (int $days, array $current, array $previous) {
    signInForAnalytics();
    connectedAnalytics();
    fakeAnalytics();

    $this->getJson("/api/v1/admin/google-analytics?days={$days}")->assertOk()->assertJsonPath('data.days', $days);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), ':batchRunReports')
        && ($request['requests'][0]['dateRanges'] ?? null) === [[...$current, 'name' => 'current'], [...$previous, 'name' => 'previous']]
        && $request->hasHeader('Authorization', 'Bearer the-access-token'));
})->with([
    'today against yesterday' => [1, ['startDate' => 'today', 'endDate' => 'today'], ['startDate' => '1daysAgo', 'endDate' => '1daysAgo']],
    'a week against the week before' => [7, ['startDate' => '6daysAgo', 'endDate' => 'today'], ['startDate' => '13daysAgo', 'endDate' => '7daysAgo']],
    'a year against the year before' => [365, ['startDate' => '364daysAgo', 'endDate' => 'today'], ['startDate' => '729daysAgo', 'endDate' => '365daysAgo']],
]);

it('rejects a period it does not offer', function () {
    signInForAnalytics();

    $this->getJson('/api/v1/admin/google-analytics?days=5')->assertUnprocessable()->assertJsonValidationErrors('days');
});

it('asks Google again only when refreshed', function () {
    signInForAnalytics();
    connectedAnalytics();
    fakeAnalytics();

    $this->getJson('/api/v1/admin/google-analytics')->assertOk();
    $asked = Http::recorded()->count();
    $this->getJson('/api/v1/admin/google-analytics')->assertOk();

    expect(Http::recorded()->count())->toBe($asked);

    $this->getJson('/api/v1/admin/google-analytics?refresh=1')->assertOk();

    expect(Http::recorded()->count())->toBeGreaterThan($asked);
});

it('keeps the rest of the report when Google refuses one part', function () {
    signInForAnalytics();
    connectedAnalytics();
    fakeAnalytics(refused: 'country');

    $report = $this->getJson('/api/v1/admin/google-analytics')->assertOk()->json('data.report');

    expect($report['countries'])->toBeNull()
        ->and($report['devices'])->toBeNull()
        ->and($report['events'])->toHaveCount(1)
        ->and($report['totals']['visitors'])->toBe(120)
        ->and($report['problems'])->toBe(['Audience: Google answered: Not allowed.']);
});

it('says what Google answered when the property cannot be read', function () {
    signInForAnalytics();
    connectedAnalytics();
    fakeAnalytics(refused: 'date');

    $this->getJson('/api/v1/admin/google-analytics')
        ->assertOk()
        ->assertJsonPath('data.report', null)
        ->assertJsonPath('data.error', 'Google answered: Not allowed.')
        ->assertJsonPath('data.connection.connected', true);
});

it('says to connect again when Google drops the sign-in', function () {
    signInForAnalytics();
    connectedAnalytics();
    fakeAnalytics(overrides: ['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);

    $this->getJson('/api/v1/admin/google-analytics')
        ->assertOk()
        ->assertJsonPath('data.error', 'Google no longer accepts this sign-in. Connect the account again.');
});

it('keeps the client secret encrypted and apart from the AdSense connection', function () {
    $admin = signInForAnalytics();

    $response = $this->putJson('/api/v1/admin/google-analytics/credentials', [
        'clientId' => ANALYTICS_CLIENT, 'clientSecret' => 'the-client-secret', 'propertyId' => '563110537',
    ])->assertOk()->assertJsonPath('data', [
        'clientId' => ANALYTICS_CLIENT, 'hasClientSecret' => true, 'connected' => false, 'connectedAt' => null, 'propertyId' => '563110537',
    ]);

    expect($response->content())->not->toContain('the-client-secret')
        ->and(Setting::query()->where('key', 'analyticsApi.clientSecret')->value('value'))->not->toContain('the-client-secret')
        ->and(AnalyticsCredentials::clientSecret())->toBe('the-client-secret')
        ->and(AdSenseCredentials::hasClient())->toBeFalse()
        ->and(ActivityLog::query()->where('user_id', $admin->id)->value('target'))->toBe('Google Analytics connection')
        ->and($this->getJson('/api/v1/settings')->content())->not->toContain('analyticsApi')
        ->and($this->getJson('/api/v1/admin/settings')->content())->not->toContain('analyticsApi');
});

it('stays connected when only the property changes, and disconnects when the client changes', function () {
    signInForAnalytics();
    connectedAnalytics();

    $this->putJson('/api/v1/admin/google-analytics/credentials', ['clientId' => ANALYTICS_CLIENT, 'clientSecret' => '', 'propertyId' => '111222333'])
        ->assertOk()
        ->assertJsonPath('data.connected', true)
        ->assertJsonPath('data.propertyId', '111222333');

    $this->putJson('/api/v1/admin/google-analytics/credentials', ['clientId' => '999-new.apps.googleusercontent.com', 'propertyId' => '111222333'])
        ->assertOk()
        ->assertJsonPath('data.connected', false);
});

it('validates the connection details', function (array $input, string $field) {
    signInForAnalytics();

    $this->putJson('/api/v1/admin/google-analytics/credentials', [
        'clientId' => ANALYTICS_CLIENT, 'clientSecret' => 'x', 'propertyId' => '563110537', ...$input,
    ])->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(AnalyticsCredentials::hasClient())->toBeFalse()
        ->and(AnalyticsCredentials::propertyId())->toBe('');
})->with([
    'something that is not a Google client ID' => [['clientId' => 'G-JHZKQFGD11'], 'clientId'],
    'no secret the first time' => [['clientSecret' => ''], 'clientSecret'],
    'the measurement ID in place of the property ID' => [['propertyId' => 'G-JHZKQFGD11'], 'propertyId'],
    'no property ID' => [['propertyId' => ''], 'propertyId'],
]);

it('connects through Google\'s sign-in with the permission to read Analytics', function () {
    signInForAnalytics();
    AnalyticsCredentials::saveClient(ANALYTICS_CLIENT, 'the-client-secret');
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['refresh_token' => 'the-refresh-token', 'access_token' => 'a', 'scope' => AnalyticsClient::SCOPE])]);

    $url = $this->postJson('/api/v1/admin/google-analytics/authorization', ['redirectUri' => ANALYTICS_CALLBACK])->assertOk()->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($query)->toMatchArray(['client_id' => ANALYTICS_CLIENT, 'redirect_uri' => ANALYTICS_CALLBACK, 'scope' => 'https://www.googleapis.com/auth/analytics.readonly', 'access_type' => 'offline']);

    $this->postJson('/api/v1/admin/google-analytics/connect', ['code' => 'the-code', 'state' => $query['state']])
        ->assertOk()
        ->assertJsonPath('data.connected', true);

    expect(AnalyticsCredentials::refreshToken())->toBe('the-refresh-token')
        ->and(AdSenseCredentials::refreshToken())->toBe('');
});

it('does not connect without the Analytics permission', function () {
    signInForAnalytics();
    AnalyticsCredentials::saveClient(ANALYTICS_CLIENT, 'the-client-secret');
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['refresh_token' => 'r', 'scope' => 'openid'])]);
    $url = $this->postJson('/api/v1/admin/google-analytics/authorization', ['redirectUri' => ANALYTICS_CALLBACK])->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    $this->postJson('/api/v1/admin/google-analytics/connect', ['code' => 'c', 'state' => $query['state']])
        ->assertUnprocessable()
        ->assertJsonPath('errors.code.0', 'The permission to view Analytics data was not ticked. Connect again and allow it.');

    expect(AnalyticsCredentials::isConnected())->toBeFalse();
});

it('starts a sign-in only for its own dashboard address', function () {
    signInForAnalytics();
    AnalyticsCredentials::saveClient(ANALYTICS_CLIENT, 'the-client-secret');

    $this->postJson('/api/v1/admin/google-analytics/authorization', ['redirectUri' => 'https://tmnsport.com/admin/google-ads/callback'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('redirectUri');
});

it('disconnects the account and shows no more figures', function () {
    signInForAnalytics();
    connectedAnalytics();
    fakeAnalytics();
    $this->getJson('/api/v1/admin/google-analytics')->assertOk();

    $this->deleteJson('/api/v1/admin/google-analytics/connection')->assertOk()->assertJsonPath('data.connected', false);

    $this->getJson('/api/v1/admin/google-analytics')->assertOk()->assertJsonPath('data.report', null);
});

it('is closed to guests and to accounts without the permission', function (string $method, string $uri) {
    $this->json($method, "/api/v1/admin/google-analytics{$uri}")->assertUnauthorized();

    signInForAnalytics(RoleEnum::USER);

    $this->json($method, "/api/v1/admin/google-analytics{$uri}")->assertForbidden();
})->with([
    ['GET', ''],
    ['PUT', '/credentials'],
    ['POST', '/authorization'],
    ['POST', '/connect'],
    ['DELETE', '/connection'],
]);

it('lets someone who may only see the dashboard read the figures but not change the connection', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('dashboard.view');
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/admin/google-analytics')->assertOk();
    $this->deleteJson('/api/v1/admin/google-analytics/connection')->assertForbidden();
});
