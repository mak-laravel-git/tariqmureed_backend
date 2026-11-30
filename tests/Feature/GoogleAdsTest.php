<?php

use App\Enums\RoleEnum;
use App\Models\ActivityLog;
use App\Models\Advertisement;
use App\Models\AdvertisementStat;
use App\Models\Article;
use App\Models\Setting;
use App\Models\TrafficVisitor;
use App\Models\User;
use App\Services\AdSense\AdSenseClient;
use App\Support\AdSenseCredentials;
use App\Support\SiteSettings;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

const ADSENSE_CLIENT = '123456789012-abc123.apps.googleusercontent.com';

const ADSENSE_CALLBACK = 'https://tmnsport.com/admin/google-ads/callback';

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    config(['sportmonks.display_timezone' => 'Asia/Dhaka']);
    Http::preventStrayRequests();
});

function signInForGoogleAds(RoleEnum $role = RoleEnum::ADMIN): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);
    Sanctum::actingAs($user);

    return $user;
}

function connectedAdSense(): void
{
    SiteSettings::update(['adsenseClientId' => 'ca-pub-9129223196750480']);
    AdSenseCredentials::saveClient(ADSENSE_CLIENT, 'the-client-secret');
    AdSenseCredentials::connect('the-refresh-token');
}

/**
 * Google's answers for an account with one site, as the AdSense Management API v2 words them.
 *
 * @param  array<string, mixed>  $overrides  URL pattern => response, in place of the usual answer.
 */
function fakeGoogle(array $overrides = []): void
{
    $headers = [
        ['name' => 'ESTIMATED_EARNINGS', 'type' => 'METRIC_CURRENCY', 'currencyCode' => 'USD'],
        ['name' => 'PAGE_VIEWS', 'type' => 'METRIC_TALLY'],
        ['name' => 'IMPRESSIONS', 'type' => 'METRIC_TALLY'],
        ['name' => 'CLICKS', 'type' => 'METRIC_TALLY'],
        ['name' => 'PAGE_VIEWS_RPM', 'type' => 'METRIC_CURRENCY', 'currencyCode' => 'USD'],
    ];
    $cells = fn (string ...$values): array => ['cells' => array_map(fn (string $value): array => ['value' => $value], $values)];
    $base = 'adsense.googleapis.com/v2/accounts/pub-9129223196750480';

    Http::fake(array_merge([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'the-access-token', 'expires_in' => 3599]),
        "{$base}/reports:generate?dateRange=LAST_30_DAYS*" => Http::response([
            'headers' => [['name' => 'DATE', 'type' => 'DIMENSION'], ...$headers],
            'startDate' => ['year' => 2026, 'month' => 11, 'day' => 28],
            'endDate' => ['year' => 2026, 'month' => 11, 'day' => 30],
            'rows' => [$cells('2026-11-29', '1.25', '400', '380', '6', '3.13')],
            'totals' => ['cells' => [[], ...$cells('1.25', '400', '380', '6', '3.13')['cells']]],
        ]),
        "{$base}/reports:generate?*" => Http::response(['headers' => $headers, 'totals' => $cells('0.42', '120', '110', '2', '3.50')]),
        "{$base}/sites" => Http::response(['sites' => [['domain' => 'tmnsport.com', 'state' => 'NEEDS_ATTENTION', 'autoAdsEnabled' => true]]]),
        "{$base}/alerts*" => Http::response(['alerts' => [['message' => 'Verify your address.', 'severity' => 'WARNING']]]),
        "{$base}/policyIssues" => Http::response([]),
        "{$base}/payments" => Http::response(['payments' => [
            ['name' => 'accounts/pub-9129223196750480/payments/unpaid', 'amount' => '$12.34'],
            ['name' => 'accounts/pub-9129223196750480/payments/2026-10-21', 'amount' => '$100.00', 'date' => ['year' => 2026, 'month' => 10, 'day' => 21]],
        ]]),
        "{$base}/adclients" => Http::response(['adClients' => [
            ['name' => 'accounts/pub-9129223196750480/adclients/ca-pub-9129223196750480', 'productCode' => 'AFC'],
        ]]),
        "{$base}/adclients/ca-pub-9129223196750480/adunits" => Http::response(['adUnits' => [
            ['name' => 'accounts/pub-9129223196750480/adclients/ca-pub-9129223196750480/adunits/4455667788', 'displayName' => 'Sidebar', 'state' => 'ACTIVE'],
        ]]),
        'adsense.googleapis.com/v2/accounts' => Http::response(['accounts' => [
            ['name' => 'accounts/pub-9129223196750480', 'displayName' => 'TMN Sport', 'state' => 'READY', 'timeZone' => ['id' => 'America/Los_Angeles']],
        ]]),
    ], $overrides));
}

it('shows what runs on every ad place with the last 30 days of the website', function () {
    $this->travelTo('2026-11-30 06:00:00');
    signInForGoogleAds();
    $banner = Advertisement::factory()->create(['placement' => 'home-top', 'name' => 'Bat shop']);
    $unit = Advertisement::factory()->create(['placement' => 'news-sidebar', 'name' => 'News unit', 'type' => Advertisement::TYPE_ADSENSE, 'image' => null, 'adsense_slot' => '4455667788']);
    Advertisement::factory()->create(['placement' => 'home-bottom', 'status' => 'Draft']);
    AdvertisementStat::query()->create(['advertisement_id' => $banner->id, 'day' => '2026-11-29', 'impressions' => 40, 'clicks' => 3]);
    AdvertisementStat::query()->create(['advertisement_id' => $banner->id, 'day' => '2026-10-01', 'impressions' => 999, 'clicks' => 99]);
    TrafficVisitor::query()->create(['day' => '2026-11-30', 'visitor' => str_repeat('a', 64), 'views' => 4, 'source' => 'Direct', 'device' => 'Mobile', 'browser' => 'Chrome', 'last_seen_at' => now()]);
    Article::factory()->create(['status' => Article::PUBLISHED, 'published_at' => now()->subDays(2)]);
    Article::factory()->create(['status' => Article::PUBLISHED, 'published_at' => now()->subDays(90)]);

    $data = $this->getJson('/api/v1/admin/google-ads')->assertOk()->json('data');
    $places = collect($data['website']['placements'])->keyBy('key');

    expect($places['home-top'])->toMatchArray(['views' => 40, 'clicks' => 3])
        ->and($places['home-top']['ad'])->toBe(['id' => (string) $banner->id, 'name' => 'Bat shop', 'type' => 'image', 'slot' => null])
        ->and($places['news-sidebar']['ad'])->toBe(['id' => (string) $unit->id, 'name' => 'News unit', 'type' => 'adsense', 'slot' => '4455667788'])
        ->and($places['home-bottom']['ad'])->toBeNull()
        ->and($data['website']['traffic'])->toBe(['visitors' => 1, 'views' => 4])
        ->and($data['website']['content'])->toBe(['published' => 2, 'publishedRecently' => 1])
        ->and($data['connection']['connected'])->toBeFalse()
        ->and($data['google'])->toBeNull()
        ->and($data['googleError'])->toBeNull();
});

it('reports what Google says about the website\'s AdSense account once connected', function () {
    signInForGoogleAds();
    connectedAdSense();
    fakeGoogle();

    $google = $this->getJson('/api/v1/admin/google-ads')->assertOk()->json('data.google');

    expect($google['account'])->toMatchArray(['id' => 'pub-9129223196750480', 'state' => 'READY'])
        ->and($google['sites'])->toBe([['domain' => 'tmnsport.com', 'state' => 'NEEDS_ATTENTION', 'autoAds' => true]])
        ->and($google['alerts'])->toBe([['message' => 'Verify your address.', 'severity' => 'WARNING']])
        ->and($google['policyIssues'])->toBe([])
        ->and($google['currency'])->toBe('USD')
        ->and($google['earnings']['today'])->toEqual(['earnings' => 0.42, 'pageViews' => 120, 'impressions' => 110, 'clicks' => 2, 'pageRpm' => 3.5])
        ->and($google['earnings']['last30Days']['earnings'])->toEqual(1.25)
        ->and(collect($google['daily'])->pluck('earnings', 'date')->all())->toEqual(['2026-11-28' => 0, '2026-11-29' => 1.25, '2026-11-30' => 0])
        ->and($google['payments'])->toBe(['unpaid' => '$12.34', 'last' => ['amount' => '$100.00', 'date' => '2026-10-21']])
        ->and($google['adUnits'])->toBe([['id' => '4455667788', 'name' => 'Sidebar', 'active' => true]])
        ->and($google['problems'])->toBe([]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'dateRange=TODAY&metrics=ESTIMATED_EARNINGS&metrics=PAGE_VIEWS')
        && $request->hasHeader('Authorization', 'Bearer the-access-token'));
});

it('asks Google again only when refreshed', function () {
    signInForGoogleAds();
    connectedAdSense();
    fakeGoogle();

    $this->getJson('/api/v1/admin/google-ads')->assertOk();
    $asked = Http::recorded()->count();
    $this->getJson('/api/v1/admin/google-ads')->assertOk();

    expect(Http::recorded()->count())->toBe($asked);

    $this->getJson('/api/v1/admin/google-ads?refresh=1')->assertOk();

    expect(Http::recorded()->count())->toBeGreaterThan($asked);
});

it('keeps the rest of the reading when Google refuses one part', function () {
    signInForGoogleAds();
    connectedAdSense();
    fakeGoogle(['adsense.googleapis.com/v2/accounts/pub-9129223196750480/payments' => Http::response(['error' => ['message' => 'Not allowed.']], 403)]);

    $google = $this->getJson('/api/v1/admin/google-ads')->assertOk()->json('data.google');

    expect($google['payments'])->toBeNull()
        ->and($google['problems'])->toBe(['Payments: Google answered: Not allowed.'])
        ->and($google['sites'])->toHaveCount(1);
});

it('never shows another AdSense account in place of the website\'s own', function () {
    signInForGoogleAds();
    connectedAdSense();
    fakeGoogle(['adsense.googleapis.com/v2/accounts' => Http::response(['accounts' => [['name' => 'accounts/pub-1111111111111111']]])]);

    $this->getJson('/api/v1/admin/google-ads')
        ->assertOk()
        ->assertJsonPath('data.google', null)
        ->assertJsonPath('data.googleError', 'The connected Google account cannot see the AdSense account of this website (ca-pub-9129223196750480). Connect the Google account that can.');
});

it('says to connect again when Google drops the sign-in', function () {
    signInForGoogleAds();
    connectedAdSense();
    fakeGoogle(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);

    $this->getJson('/api/v1/admin/google-ads')
        ->assertOk()
        ->assertJsonPath('data.googleError', 'Google no longer accepts this sign-in. Connect the account again.')
        ->assertJsonPath('data.website.days', 30);
});

it('keeps the client secret encrypted and never sends it back', function () {
    $admin = signInForGoogleAds();

    $response = $this->putJson('/api/v1/admin/google-ads/credentials', ['clientId' => ADSENSE_CLIENT, 'clientSecret' => 'the-client-secret'])
        ->assertOk()
        ->assertJsonPath('data', ['clientId' => ADSENSE_CLIENT, 'hasClientSecret' => true, 'connected' => false, 'connectedAt' => null]);

    expect($response->content())->not->toContain('the-client-secret')
        ->and(Setting::query()->where('key', 'adsenseApi.clientSecret')->value('value'))->not->toContain('the-client-secret')
        ->and(AdSenseCredentials::clientSecret())->toBe('the-client-secret')
        ->and(ActivityLog::query()->where('user_id', $admin->id)->value('target'))->toBe('Google AdSense connection')
        ->and($this->getJson('/api/v1/settings')->content())->not->toContain('adsenseApi')
        ->and($this->getJson('/api/v1/admin/settings')->content())->not->toContain('adsenseApi');
});

it('keeps the saved secret when it is left blank, and disconnects when the client changes', function () {
    signInForGoogleAds();
    connectedAdSense();

    $this->putJson('/api/v1/admin/google-ads/credentials', ['clientId' => ADSENSE_CLIENT, 'clientSecret' => ''])
        ->assertOk()
        ->assertJsonPath('data.connected', true);

    $this->putJson('/api/v1/admin/google-ads/credentials', ['clientId' => '999-new.apps.googleusercontent.com'])
        ->assertOk()
        ->assertJsonPath('data.connected', false);

    expect(AdSenseCredentials::clientSecret())->toBe('the-client-secret');
});

it('validates the OAuth client', function (array $input, string $field) {
    signInForGoogleAds();

    $this->putJson('/api/v1/admin/google-ads/credentials', $input)->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(AdSenseCredentials::hasClient())->toBeFalse();
})->with([
    'something that is not a Google client ID' => [['clientId' => 'ca-pub-9129223196750480', 'clientSecret' => 'x'], 'clientId'],
    'no secret the first time' => [['clientId' => ADSENSE_CLIENT], 'clientSecret'],
]);

it('connects the account through Google\'s sign-in', function () {
    signInForGoogleAds();
    AdSenseCredentials::saveClient(ADSENSE_CLIENT, 'the-client-secret');
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['refresh_token' => 'the-refresh-token', 'access_token' => 'a', 'scope' => AdSenseClient::SCOPE])]);

    $url = $this->postJson('/api/v1/admin/google-ads/authorization', ['redirectUri' => ADSENSE_CALLBACK])->assertOk()->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($url)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?')
        ->and($query)->toMatchArray(['client_id' => ADSENSE_CLIENT, 'redirect_uri' => ADSENSE_CALLBACK, 'scope' => AdSenseClient::SCOPE, 'access_type' => 'offline']);

    $this->postJson('/api/v1/admin/google-ads/connect', ['code' => 'the-code', 'state' => $query['state']])
        ->assertOk()
        ->assertJsonPath('data.connected', true);

    expect(AdSenseCredentials::refreshToken())->toBe('the-refresh-token');
    Http::assertSent(fn (Request $request): bool => $request['code'] === 'the-code' && $request['redirect_uri'] === ADSENSE_CALLBACK);
});

it('refuses a sign-in that was not started here, and one used twice', function () {
    signInForGoogleAds();
    AdSenseCredentials::saveClient(ADSENSE_CLIENT, 'the-client-secret');
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['refresh_token' => 'r', 'scope' => AdSenseClient::SCOPE])]);
    $url = $this->postJson('/api/v1/admin/google-ads/authorization', ['redirectUri' => ADSENSE_CALLBACK])->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    $this->postJson('/api/v1/admin/google-ads/connect', ['code' => 'c', 'state' => 'forged'])->assertUnprocessable()->assertJsonValidationErrors('state');
    $this->postJson('/api/v1/admin/google-ads/connect', ['code' => 'c', 'state' => $query['state']])->assertUnprocessable()->assertJsonValidationErrors('state');

    Http::assertNothingSent();
    expect(AdSenseCredentials::isConnected())->toBeFalse();
});

it('does not connect without a lasting sign-in or the AdSense permission', function (array $answer, string $message) {
    signInForGoogleAds();
    AdSenseCredentials::saveClient(ADSENSE_CLIENT, 'the-client-secret');
    Http::fake(['oauth2.googleapis.com/token' => Http::response($answer)]);
    $url = $this->postJson('/api/v1/admin/google-ads/authorization', ['redirectUri' => ADSENSE_CALLBACK])->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    $this->postJson('/api/v1/admin/google-ads/connect', ['code' => 'c', 'state' => $query['state']])
        ->assertUnprocessable()
        ->assertJsonPath('errors.code.0', $message);

    expect(AdSenseCredentials::isConnected())->toBeFalse();
})->with([
    'no refresh token' => [['access_token' => 'a'], 'Google did not give a lasting sign-in. Remove this app from your Google account permissions, then connect again.'],
    'permission unticked' => [['refresh_token' => 'r', 'scope' => 'openid'], 'The permission to view AdSense data was not ticked. Connect again and allow it.'],
]);

it('starts a sign-in only for the dashboard callback and once the client is saved', function () {
    signInForGoogleAds();

    $this->postJson('/api/v1/admin/google-ads/authorization', ['redirectUri' => ADSENSE_CALLBACK])->assertUnprocessable();

    AdSenseCredentials::saveClient(ADSENSE_CLIENT, 'the-client-secret');

    $this->postJson('/api/v1/admin/google-ads/authorization', ['redirectUri' => 'https://evil.example/collect'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('redirectUri');
    $this->postJson('/api/v1/admin/google-ads/authorization', ['redirectUri' => 'http://localhost:3000/admin/google-ads/callback'])->assertOk();
});

it('disconnects the account', function () {
    signInForGoogleAds();
    connectedAdSense();

    $this->deleteJson('/api/v1/admin/google-ads/connection')->assertOk()->assertJsonPath('data.connected', false);

    expect(AdSenseCredentials::refreshToken())->toBe('')
        ->and(AdSenseCredentials::hasClient())->toBeTrue();
});

it('saves the ad unit for empty places and gives it to the website', function () {
    signInForGoogleAds();

    $this->putJson('/api/v1/admin/settings', ['adsenseDefaultSlot' => '4455667788'])->assertOk();

    $this->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.adsenseDefaultSlot', '4455667788');
});

it('rejects an ad unit ID that is not a number', function () {
    signInForGoogleAds();

    $this->putJson('/api/v1/admin/settings', ['adsenseDefaultSlot' => 'ca-pub-9129223196750480'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('adsenseDefaultSlot');
});

it('switches the sample ads off and on for the website', function () {
    signInForGoogleAds();

    $this->putJson('/api/v1/admin/settings', ['showSampleAds' => false])->assertOk();

    $this->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.showSampleAds', false);

    $this->putJson('/api/v1/admin/settings', ['showSampleAds' => true])->assertOk();

    $this->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.showSampleAds', true);
});

it('is closed to guests and to accounts without the permission', function (string $method, string $uri) {
    $this->json($method, "/api/v1/admin/google-ads{$uri}")->assertUnauthorized();

    signInForGoogleAds(RoleEnum::USER);

    $this->json($method, "/api/v1/admin/google-ads{$uri}")->assertForbidden();
})->with([
    ['GET', ''],
    ['PUT', '/credentials'],
    ['POST', '/authorization'],
    ['POST', '/connect'],
    ['DELETE', '/connection'],
]);
