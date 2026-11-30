<?php

use App\Enums\RoleEnum;
use App\Models\Advertisement;
use App\Models\AdvertisementStat;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    config(['sportmonks.display_timezone' => 'Asia/Dhaka']);
});

function signInForAdReport(RoleEnum $role = RoleEnum::ADMIN): void
{
    $user = User::factory()->create();
    $user->assignRole($role->value);
    Sanctum::actingAs($user);
}

it('adds views and clicks of a running ad to one row per day', function () {
    $this->travelTo('2026-11-30 06:00:00');
    $ad = Advertisement::factory()->create();

    foreach (['view', 'view', 'view', 'click'] as $event) {
        $this->postJson("/api/v1/ads/{$ad->id}/events", ['event' => $event])->assertNoContent();
    }

    // 20:00 UTC is already the next day in Dhaka.
    $this->travelTo('2026-11-30 20:00:00');
    $this->postJson("/api/v1/ads/{$ad->id}/events", ['event' => 'view'])->assertNoContent();

    expect(AdvertisementStat::query()->orderBy('day')->get()->map(fn (AdvertisementStat $row): array => [substr((string) $row->day, 0, 10), (int) $row->impressions, (int) $row->clicks])->all())
        ->toBe([['2026-11-30', 3, 1], ['2026-12-01', 1, 0]]);
});

it('does not count ads that are not running, unknown ads or unknown events', function () {
    $draft = Advertisement::factory()->create(['status' => 'Draft']);
    $ended = Advertisement::factory()->create(['ends_at' => now()->subDay()]);
    $running = Advertisement::factory()->create();

    $this->postJson("/api/v1/ads/{$draft->id}/events", ['event' => 'view'])->assertNotFound();
    $this->postJson("/api/v1/ads/{$ended->id}/events", ['event' => 'click'])->assertNotFound();
    $this->postJson('/api/v1/ads/999999/events', ['event' => 'view'])->assertNotFound();
    $this->postJson("/api/v1/ads/{$running->id}/events", ['event' => 'purchase'])->assertUnprocessable()->assertJsonValidationErrors('event');

    expect(AdvertisementStat::query()->count())->toBe(0);
});

it('limits how many events one visitor can send in a minute', function () {
    $ad = Advertisement::factory()->create();
    $send = fn (string $visitor) => $this->postJson("/api/v1/ads/{$ad->id}/events", ['event' => 'view'], ['X-Visitor-Ip' => $visitor]);

    foreach (range(1, 60) as $attempt) {
        $send('203.0.113.5')->assertNoContent();
    }

    $send('203.0.113.5')->assertTooManyRequests();
    $send('203.0.113.6')->assertNoContent();
});

it('reports totals, each ad and each day to someone who manages advertisements', function () {
    $this->travelTo('2026-11-30 06:00:00');
    $banner = Advertisement::factory()->create(['name' => 'Banner', 'placement' => 'home-top']);
    $unit = Advertisement::factory()->adsense()->create(['name' => 'Unit', 'placement' => 'news-sidebar']);
    $quiet = Advertisement::factory()->create(['name' => 'Old', 'status' => 'Archived']);

    AdvertisementStat::factory()->for($banner)->create(['day' => '2026-11-30', 'impressions' => 200, 'clicks' => 5]);
    AdvertisementStat::factory()->for($banner)->create(['day' => '2026-11-24', 'impressions' => 100, 'clicks' => 1]);
    AdvertisementStat::factory()->for($banner)->create(['day' => '2026-11-23', 'impressions' => 999, 'clicks' => 99]);
    AdvertisementStat::factory()->for($unit)->create(['day' => '2026-11-30', 'impressions' => 50]);

    signInForAdReport();

    $report = $this->getJson('/api/v1/admin/advertisements/report?days=7')->assertOk()->json('data');

    expect($report['totals'])->toBe(['views' => 350, 'clicks' => 6, 'ctr' => 2])
        ->and(array_column($report['ads'], 'title'))->toBe(['Banner', 'Unit'])
        ->and($report['ads'][0])->toMatchArray(['views' => 300, 'clicks' => 6, 'ctr' => 2, 'running' => true])
        ->and($report['ads'][1])->toMatchArray(['views' => 50, 'clicks' => null, 'ctr' => null])
        ->and($report['daily'])->toHaveCount(7)
        ->and($report['daily'][0])->toBe(['date' => '2026-11-24', 'views' => 100, 'clicks' => 1])
        ->and($report['daily'][6])->toBe(['date' => '2026-11-30', 'views' => 250, 'clicks' => 5]);

    $this->getJson('/api/v1/admin/advertisements/report?days=5')->assertUnprocessable()->assertJsonValidationErrors('days');
});

it('keeps the ad report behind the advertisements permission', function () {
    $this->getJson('/api/v1/admin/advertisements/report')->assertUnauthorized();

    signInForAdReport(RoleEnum::USER);

    $this->getJson('/api/v1/admin/advertisements/report')->assertForbidden();
});
