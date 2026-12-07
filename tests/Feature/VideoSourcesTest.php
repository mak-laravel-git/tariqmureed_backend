<?php

use App\Enums\RoleEnum;
use App\Models\User;
use App\Support\ArticleBody;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Http::preventStrayRequests();

    $user = User::factory()->create();
    $user->assignRole(RoleEnum::ADMIN->value);
    Sanctum::actingAs($user);
});

it('stores MOV and M4V videos as MP4 files browsers can play', function (string $name, string $mime) {
    Storage::fake('public');

    $url = $this->postJson('/api/v1/admin/media', ['file' => UploadedFile::fake()->create($name, 200, $mime)])
        ->assertCreated()
        ->assertJsonPath('data.type', 'video')
        ->json('data.url');

    expect($url)->toEndWith('.mp4')
        ->and(Storage::disk('public')->files('media/videos'))->toHaveCount(1);
})->with([
    'an iPhone MOV' => ['clip.mov', 'video/quicktime'],
    'an M4V' => ['clip.m4v', 'video/x-m4v'],
]);

it('marks a video taken from another site\'s embed code', function () {
    expect(ArticleBody::blocks('[video](https://player.example.com/e/9){embed=yes ratio=4:3}')[0])
        ->toMatchArray(['embed' => true, 'ratio' => '4:3'])
        ->and(ArticleBody::blocks('[video](https://player.example.com/e/9){embed=no}')[0])
        ->not->toHaveKey('embed');
});

it('finds where a short video link leads', function (string $link, array $redirects, string $expected) {
    Http::fake(collect($redirects)->map(fn (string $target) => Http::response('', 302, ['Location' => $target]))->all());

    $this->postJson('/api/v1/admin/articles/video-link', ['url' => $link])
        ->assertOk()
        ->assertJsonPath('data.url', $expected);

    Http::assertSentCount(count($redirects));
})->with([
    'a TikTok short link' => [
        'https://vm.tiktok.com/ZMabc/',
        ['https://vm.tiktok.com/ZMabc/' => 'https://www.tiktok.com/@icc/video/7301234567890123456'],
        'https://www.tiktok.com/@icc/video/7301234567890123456',
    ],
    'a Facebook share link behind the login page' => [
        'https://www.facebook.com/share/v/1AbC/',
        ['https://www.facebook.com/share/v/1AbC/' => 'https://www.facebook.com/login/?next=https%3A%2F%2Fwww.facebook.com%2Fwatch%2F%3Fv%3D123'],
        'https://www.facebook.com/watch/?v=123',
    ],
]);

it('requests nothing but Facebook and TikTok short links', function (string $link) {
    Http::fake();

    $this->postJson('/api/v1/admin/articles/video-link', ['url' => $link])->assertUnprocessable();

    Http::assertNothingSent();
})->with([
    'another site' => ['https://example.com/share/v/1'],
    'a look-alike host' => ['https://fb.watch.example.com/abc'],
    'an internal address' => ['https://127.0.0.1/t/abc'],
    'a port' => ['https://fb.watch:8443/abc'],
    'not https' => ['http://vm.tiktok.com/abc'],
]);

it('does not follow a redirect that leaves the platform', function () {
    Http::fake(['*' => Http::response('', 302, ['Location' => 'https://example.com/video'])]);

    $this->postJson('/api/v1/admin/articles/video-link', ['url' => 'https://fb.watch/abc'])->assertUnprocessable();

    Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://fb.watch/abc');
    Http::assertSentCount(1);
});

it('lets only someone who may write or edit stories look up a link', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/admin/articles/video-link', ['url' => 'https://fb.watch/abc'])->assertForbidden();
});
