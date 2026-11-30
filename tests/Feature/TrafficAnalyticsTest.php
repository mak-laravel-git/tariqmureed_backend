<?php

use App\Enums\RoleEnum;
use App\Models\Article;
use App\Models\TrafficPage;
use App\Models\TrafficVisitor;
use App\Models\User;
use App\Support\VisitorDevice;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

const WINDOWS_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36';

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    config(['sportmonks.display_timezone' => 'Asia/Dhaka']);
});

function recordVisit(string $path, string $address = '203.0.113.5', string $agent = IPHONE, ?string $source = null): void
{
    test()->postJson('/api/v1/visits', ['path' => $path, 'source' => $source], ['X-Visitor-Ip' => $address, 'X-Visitor-Agent' => $agent])
        ->assertNoContent();
}

it('counts a visitor once a day, with every page they open', function () {
    $this->travelTo('2026-11-30 06:00:00');

    recordVisit('/news/big-win?utm_source=x', source: 'www.Google.com');
    recordVisit('/schedule/', source: 'facebook.com');
    recordVisit('/', '203.0.113.9', WINDOWS_CHROME);

    $first = TrafficVisitor::query()->orderBy('id')->first();

    expect(TrafficVisitor::query()->count())->toBe(2)
        ->and($first->only(['device', 'browser', 'source', 'views']))->toBe(['device' => 'Mobile', 'browser' => 'Safari', 'source' => 'google.com', 'views' => 2])
        ->and(TrafficPage::query()->orderBy('path')->pluck('views', 'path')->all())->toBe(['/' => 1, '/news/big-win' => 1, '/schedule' => 1]);
});

it('keeps no address and cannot join the same visitor across days', function () {
    $this->travelTo('2026-11-30 06:00:00');
    recordVisit('/');
    $this->travelTo('2026-12-01 06:00:00');
    recordVisit('/');

    $codes = TrafficVisitor::query()->pluck('visitor');

    expect($codes->unique()->count())->toBe(2)
        ->and(json_encode(TrafficVisitor::query()->get()))->not->toContain('203.0.113.5');
});

it('leaves out crawlers, the dashboard and staff profile addresses', function () {
    recordVisit('/news', agent: 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');
    recordVisit('/news', agent: '');
    recordVisit('/admin/settings');
    recordVisit('/staff/secret-code');

    $this->postJson('/api/v1/visits', ['path' => 'https://elsewhere.example'])->assertUnprocessable()->assertJsonValidationErrors('path');

    expect(TrafficVisitor::query()->count())->toBe(0)->and(TrafficPage::query()->count())->toBe(0);
});

it('recognises devices and browsers', function (string $agent, string $device, string $browser) {
    expect(VisitorDevice::device($agent))->toBe($device)->and(VisitorDevice::browser($agent))->toBe($browser);
})->with([
    'iphone' => [IPHONE, 'Mobile', 'Safari'],
    'windows' => [WINDOWS_CHROME, 'Desktop', 'Chrome'],
    'android tablet' => ['Mozilla/5.0 (Linux; Android 14; SM-X710) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36', 'Tablet', 'Chrome'],
    'edge' => ['Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36 Edg/140.0', 'Desktop', 'Edge'],
]);

it('reports totals, days, pages, sources and devices to the dashboard', function () {
    $this->travelTo('2026-11-30 06:00:00');
    Article::factory()->create(['slug' => 'big-win', 'title' => 'A big win']);

    TrafficVisitor::factory()->create(['day' => '2026-11-30', 'views' => 3, 'source' => 'google.com']);
    TrafficVisitor::factory()->create(['day' => '2026-11-30', 'views' => 1, 'device' => 'Desktop', 'last_seen_at' => now()->subHour()]);
    TrafficVisitor::factory()->create(['day' => '2026-11-24', 'views' => 2, 'source' => 'google.com', 'last_seen_at' => now()->subDays(6)]);
    TrafficVisitor::factory()->create(['day' => '2026-11-23', 'views' => 9, 'last_seen_at' => now()->subDays(7)]);
    TrafficPage::factory()->create(['day' => '2026-11-30', 'path' => '/news/big-win', 'views' => 4]);
    TrafficPage::factory()->create(['day' => '2026-11-24', 'path' => '/schedule', 'views' => 2]);
    TrafficPage::factory()->create(['day' => '2026-11-23', 'path' => '/old', 'views' => 9]);

    $user = User::factory()->create();
    $user->assignRole(RoleEnum::ADMIN->value);
    Sanctum::actingAs($user);

    $report = $this->getJson('/api/v1/admin/analytics?days=7')->assertOk()->json('data');

    expect($report['totals'])->toBe(['visitors' => 3, 'views' => 6])
        ->and($report['previous'])->toBe(['visitors' => 1, 'views' => 9])
        ->and($report['online'])->toBe(1)
        ->and($report['daily'])->toHaveCount(7)
        ->and($report['daily'][6])->toBe(['date' => '2026-11-30', 'visitors' => 2, 'views' => 4])
        ->and($report['pages'])->toBe([
            ['path' => '/news/big-win', 'title' => 'A big win', 'views' => 4],
            ['path' => '/schedule', 'title' => 'Match Schedule', 'views' => 2],
        ])
        ->and($report['sources'])->toBe([['name' => 'google.com', 'visitors' => 2], ['name' => 'Direct', 'visitors' => 1]])
        ->and($report['devices'])->toBe([['name' => 'Mobile', 'visitors' => 2], ['name' => 'Desktop', 'visitors' => 1]]);

    $this->getJson('/api/v1/admin/analytics?days=3')->assertUnprocessable()->assertJsonValidationErrors('days');
});

it('keeps the analytics behind the dashboard permission', function () {
    $this->getJson('/api/v1/admin/analytics')->assertUnauthorized();

    $user = User::factory()->create();
    $user->assignRole(RoleEnum::USER->value);
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/admin/analytics')->assertForbidden();
});

it('removes rows older than the keeping time', function () {
    TrafficVisitor::factory()->create(['day' => now()->subDays(TrafficVisitor::KEEP_DAYS + 5)->toDateString()]);
    TrafficPage::factory()->create(['day' => now()->subDays(TrafficVisitor::KEEP_DAYS + 5)->toDateString()]);
    TrafficVisitor::factory()->create();

    $this->artisan('model:prune', ['--model' => [TrafficVisitor::class, TrafficPage::class]])->assertSuccessful();

    expect(TrafficVisitor::query()->count())->toBe(1)->and(TrafficPage::query()->count())->toBe(0);
});
