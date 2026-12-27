<?php

use App\Enums\RoleEnum;
use App\Models\User;
use App\Models\Video;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

function signInForVideos(RoleEnum $role = RoleEnum::ADMIN): void
{
    test()->seed([PermissionSeeder::class, RoleSeeder::class]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $user = User::factory()->create();
    $user->assignRole($role->value);
    Sanctum::actingAs($user);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function videoForm(array $overrides = []): array
{
    return [
        'title' => 'Last over thriller',
        'subtitle' => 'Highlights',
        'source' => 'file',
        'url' => 'https://api.example.com/storage/media/videos/last-over.mp4',
        'status' => 'Published',
        'duration' => '4:32',
        ...$overrides,
    ];
}

it('shows only published videos whose time has come', function () {
    Video::factory()->create(['title' => 'Live now', 'slug' => 'live-now']);
    Video::factory()->draft()->create(['slug' => 'a-draft']);
    Video::factory()->create(['slug' => 'later', 'published_at' => now()->addDay()]);
    Video::factory()->create(['slug' => 'old', 'status' => Video::ARCHIVED]);

    $page = $this->getJson('/api/v1/videos')->assertOk()->json('data');

    expect(collect($page['videos'])->pluck('slug')->all())->toBe(['live-now'])
        ->and($page['total'])->toBe(1)
        ->and($page['featured'])->toBeNull();

    $this->getJson('/api/v1/videos/a-draft')->assertNotFound();
    $this->getJson('/api/v1/exists/videos/live-now')->assertOk()->assertJsonPath('data.exists', true);
    $this->getJson('/api/v1/exists/videos/later')->assertOk()->assertJsonPath('data.exists', false);
});

it('puts the featured clip apart, filters by category and limits the list', function () {
    Video::factory()->create(['slug' => 'big-one', 'is_featured' => true, 'category' => 'Highlights', 'published_at' => now()->subDay()]);
    Video::factory()->create(['slug' => 'talk', 'category' => 'Interviews', 'published_at' => now()->subHours(2)]);
    Video::factory()->create(['slug' => 'recap', 'category' => 'Highlights', 'published_at' => now()->subHours(3)]);
    Video::factory()->create(['slug' => 'recap-2', 'category' => 'Highlights', 'published_at' => now()->subHours(4)]);

    $all = $this->getJson('/api/v1/videos?limit=2')->assertOk()->json('data');

    expect($all['featured']['slug'])->toBe('big-one')
        ->and(collect($all['videos'])->pluck('slug')->all())->toBe(['talk', 'recap'])
        ->and($all['total'])->toBe(3)
        ->and($all['categories'])->toBe(['Highlights', 'Interviews']);

    $interviews = $this->getJson('/api/v1/videos?category=interviews')->assertOk()->json('data');

    expect($interviews['featured'])->toBeNull()
        ->and(collect($interviews['videos'])->pluck('slug')->all())->toBe(['talk']);
});

it('counts a view and gives a YouTube link its own still picture', function () {
    Video::factory()->link()->create(['slug' => 'from-youtube']);
    Video::factory()->create(['slug' => 'uploaded']);

    $this->getJson('/api/v1/videos/from-youtube')->assertOk()
        ->assertJsonPath('data.thumbnail', 'https://img.youtube.com/vi/dQw4w9WgXcQ/hqdefault.jpg')
        ->assertJsonPath('data.source', 'link');

    $this->getJson('/api/v1/videos/uploaded')->assertOk()->assertJsonPath('data.thumbnail', '/images/news/stadium-lights.jpg');

    expect(Video::query()->where('slug', 'from-youtube')->value('views'))->toBe(1);
});

it('lists the newest four for the home page', function () {
    Video::factory()->count(6)->create();

    $this->getJson('/api/v1/videos/highlights')->assertOk()->assertJsonCount(4, 'data');
});

it('adds a video from the dashboard and publishes it at once', function () {
    signInForVideos();

    $this->postJson('/api/v1/admin/videos', videoForm(['notes' => 'The final over.', 'featured' => true]))
        ->assertCreated()
        ->assertJsonPath('data.title', 'Last over thriller')
        ->assertJsonPath('data.slug', 'last-over-thriller')
        ->assertJsonPath('data.status', 'Published');

    $video = Video::query()->firstOrFail();

    expect($video->is_featured)->toBeTrue()
        ->and($video->published_at)->not->toBeNull()
        ->and($video->description)->toBe('The final over.');

    $this->getJson('/api/v1/videos')->assertOk()->assertJsonPath('data.featured.slug', 'last-over-thriller');
});

it('keeps a draft hidden and shows a future publication as scheduled', function () {
    signInForVideos();

    $this->postJson('/api/v1/admin/videos', videoForm(['title' => 'Draft clip', 'status' => 'Draft']))->assertCreated();
    $this->postJson('/api/v1/admin/videos', videoForm(['title' => 'Later clip', 'publishAt' => now()->addDays(2)->format('Y-m-d\TH:i')]))
        ->assertCreated()
        ->assertJsonPath('data.status', 'Scheduled')
        ->assertJsonPath('data.rawStatus', 'Published');

    $this->getJson('/api/v1/videos')->assertOk()->assertJsonPath('data.total', 0);
});

it('adds a video by the link of a video site', function () {
    signInForVideos();

    $this->postJson('/api/v1/admin/videos', videoForm(['source' => 'link', 'url' => 'https://youtu.be/dQw4w9WgXcQ']))
        ->assertCreated()
        ->assertJsonPath('data.owner', 'Video link')
        ->assertJsonPath('data.thumbnail', 'https://img.youtube.com/vi/dQw4w9WgXcQ/hqdefault.jpg');
});

it('rejects a file that is not a video, a bad link and a bad length', function () {
    signInForVideos();

    $this->postJson('/api/v1/admin/videos', videoForm(['url' => 'https://api.example.com/storage/media/photo.jpg']))
        ->assertUnprocessable()->assertJsonValidationErrors(['url']);
    $this->postJson('/api/v1/admin/videos', videoForm(['source' => 'link', 'url' => 'not a link']))
        ->assertUnprocessable()->assertJsonValidationErrors(['url']);
    $this->postJson('/api/v1/admin/videos', videoForm(['duration' => 'long']))
        ->assertUnprocessable()->assertJsonValidationErrors(['duration']);
    $this->postJson('/api/v1/admin/videos', videoForm(['title' => '']))
        ->assertUnprocessable()->assertJsonValidationErrors(['title']);
});

it('edits and deletes a video', function () {
    signInForVideos();
    $video = Video::factory()->create(['title' => 'Old title', 'slug' => 'old-title']);

    $this->putJson("/api/v1/admin/videos/{$video->id}", videoForm(['title' => 'New title', 'status' => 'Archived']))
        ->assertOk()->assertJsonPath('data.title', 'New title')->assertJsonPath('data.status', 'Archived');

    expect($video->refresh()->slug)->toBe('old-title');

    $this->getJson('/api/v1/videos/old-title')->assertNotFound();
    $this->deleteJson("/api/v1/admin/videos/{$video->id}")->assertNoContent();

    expect(Video::query()->count())->toBe(0);
});

it('lists the videos in the dashboard with their kind and a search', function () {
    signInForVideos();
    Video::factory()->create(['title' => 'Semi-final recap']);
    Video::factory()->link()->create(['title' => 'Press conference']);

    $this->getJson('/api/v1/admin/videos?q=press')->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.owner', 'Video link');
});

it('keeps the video screens from staff who may not use the media library', function () {
    $this->getJson('/api/v1/admin/videos')->assertUnauthorized();

    signInForVideos(RoleEnum::USER);

    $this->getJson('/api/v1/admin/videos')->assertForbidden();
    $this->postJson('/api/v1/admin/videos', videoForm())->assertForbidden();
});

it('lists published videos in the sitemap', function () {
    Video::factory()->create(['slug' => 'in-sitemap']);
    Video::factory()->draft()->create(['slug' => 'not-in-sitemap']);

    expect($this->getJson('/api/v1/sitemap')->assertOk()->json('data.videos'))->toBe(['in-sitemap']);
});
