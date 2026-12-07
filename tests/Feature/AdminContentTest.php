<?php

use App\Enums\RoleEnum;
use App\Models\ActivityLog;
use App\Models\Advertisement;
use App\Models\Article;
use App\Models\Category;
use App\Models\MediaAsset;
use App\Models\User;
use App\Models\Writer;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function signInForContent(RoleEnum $role = RoleEnum::ADMIN): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);
    Sanctum::actingAs($user);

    return $user;
}

it('keeps every content module behind its permission', function () {
    signInForContent(RoleEnum::USER);

    foreach (['articles', 'categories', 'writers', 'advertisements', 'media', 'activity-logs'] as $module) {
        $this->getJson("/api/v1/admin/{$module}")->assertForbidden();
    }

    $this->postJson('/api/v1/admin/articles', ['title' => 'X', 'status' => 'Draft'])->assertForbidden();
});

it('writes an article, creates its category and credits the author', function () {
    $writer = Writer::factory()->create(['name' => 'Nadia Rahman']);
    signInForContent();

    $response = $this->postJson('/api/v1/admin/articles', [
        'title' => 'A Big Win In Dhaka',
        'subtitle' => 'International',
        'owner' => 'Nadia Rahman',
        'status' => 'Published',
        'summary' => 'Short summary.',
        'body' => "First paragraph.\n\n## A heading\n\n> A quote\n\nLast paragraph.",
        'tags' => 'bpl, dhaka',
    ])->assertCreated();

    $article = Article::query()->firstOrFail();

    expect($article)
        ->slug->toBe('a-big-win-in-dhaka')
        ->writer_id->toBe($writer->id)
        ->published_at->not->toBeNull()
        ->and($response->json('data'))->toMatchArray(['subtitle' => 'International', 'owner' => 'Nadia Rahman', 'status' => 'Published'])
        ->and(Category::query()->where('name', 'International')->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'created')->where('subject', 'article')->exists())->toBeTrue();
});

it('shows published articles on the public site and keeps drafts private', function () {
    $this->getJson('/api/v1/articles/featured')->assertNotFound();
    $this->getJson('/api/v1/news')->assertNotFound();

    $category = Category::factory()->create(['name' => 'International', 'slug' => 'international']);
    $writer = Writer::factory()->create();
    $published = Article::factory()->for($category)->for($writer)->create([
        'title' => 'Published Story',
        'slug' => 'published-story',
        'body' => "Lead paragraph here.\n\n## Middle heading\n\n> Wise words\n\nClosing paragraph.",
        'tags' => 'one, two',
    ]);
    Article::factory()->draft()->create(['title' => 'Secret Draft', 'slug' => 'secret-draft']);
    Article::factory()->create(['slug' => 'later', 'status' => Article::SCHEDULED, 'published_at' => now()->addDay()]);

    $this->getJson('/api/v1/articles/featured')->assertOk()->assertJsonPath('data.lead.slug', 'published-story');
    $this->getJson('/api/v1/articles?per_page=5')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/articles/top-headlines')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/articles/most-read')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/articles/secret-draft')->assertNotFound();
    $this->getJson('/api/v1/articles/later')->assertNotFound();

    $detail = $this->getJson('/api/v1/articles/published-story')->assertOk()->json('data');

    expect(array_column($detail['blocks'], 'type'))->toBe(['lead', 'heading', 'quote', 'paragraph'])
        ->and($detail['tags'])->toBe(['one', 'two'])
        ->and($detail['breadcrumb'])->toBe(['International'])
        ->and($detail['category'])->toBe('International')
        ->and($published->refresh()->views)->toBeGreaterThan(0);

    $news = $this->getJson('/api/v1/news?limit=5')->assertOk()->json('data');

    expect($news['featured'])->toBeNull()
        ->and(array_column($news['articles'], 'slug'))->toBe(['published-story'])
        ->and($news['categories'])->toBe([['slug' => 'international', 'name' => 'International']])
        ->and($news['total'])->toBe(1);
});

it('filters the news page by category', function () {
    $cricket = Category::factory()->create(['name' => 'Cricket', 'slug' => 'cricket']);
    $other = Category::factory()->create(['name' => 'Other', 'slug' => 'other']);
    Article::factory()->for($cricket)->count(2)->create();
    Article::factory()->for($other)->create(['is_featured' => true]);

    $this->getJson('/api/v1/news?category=cricket')
        ->assertOk()
        ->assertJsonPath('data.featured', null)
        ->assertJsonCount(2, 'data.articles')
        ->assertJsonPath('data.total', 2);
});

it('leads the news page with the newest featured story only, and lists the others by date', function () {
    Article::factory()->create(['slug' => 'latest', 'published_at' => now()->subHour()]);
    Article::factory()->create(['slug' => 'featured', 'is_featured' => true, 'published_at' => now()->subDay()]);
    Article::factory()->create(['slug' => 'older-featured', 'is_featured' => true, 'published_at' => now()->subDays(2)]);
    Article::factory()->create(['slug' => 'oldest', 'published_at' => now()->subDays(3)]);
    Article::factory()->draft()->create(['slug' => 'featured-draft', 'is_featured' => true]);

    $news = $this->getJson('/api/v1/news?limit=2')->assertOk()->json('data');

    expect($news['featured']['slug'])->toBe('featured')
        ->and(array_column($news['articles'], 'slug'))->toBe(['latest', 'older-featured'])
        ->and($news['total'])->toBe(3);
});

it('lists authors who have published stories', function () {
    $this->getJson('/api/v1/writers')->assertNotFound();

    $writer = Writer::factory()->create(['slug' => 'nadia-rahman']);
    Article::factory()->for($writer)->create();

    $this->getJson('/api/v1/writers')->assertOk()->assertJsonPath('data.0.articleCount', 1);
    $this->getJson('/api/v1/writers/nadia-rahman')->assertOk()->assertJsonPath('data.slug', 'nadia-rahman');
});

it('lists the published stories of one author newest first and picks up new ones straight away', function () {
    $writer = Writer::factory()->create(['slug' => 'azmat-nawaz']);
    $other = Writer::factory()->create(['slug' => 'someone-else']);

    Article::factory()->for($writer)->create(['title' => 'Oldest', 'slug' => 'oldest', 'published_at' => now()->subDays(3)]);
    Article::factory()->for($writer)->create(['title' => 'Newest', 'slug' => 'newest', 'published_at' => now()->subHour()]);
    Article::factory()->for($writer)->create(['title' => 'Middle', 'slug' => 'middle', 'published_at' => now()->subDay()]);
    Article::factory()->for($writer)->draft()->create(['title' => 'Secret draft', 'slug' => 'secret-draft']);
    Article::factory()->for($writer)->create(['slug' => 'later', 'status' => Article::SCHEDULED, 'published_at' => now()->addDay()]);
    Article::factory()->for($other)->create(['title' => 'Not mine', 'slug' => 'not-mine']);

    $this->getJson('/api/v1/writers/azmat-nawaz/articles')
        ->assertOk()
        ->assertJsonPath('data.total', 3)
        ->assertJsonPath('data.articles.0.slug', 'newest')
        ->assertJsonPath('data.articles.1.slug', 'middle')
        ->assertJsonPath('data.articles.2.slug', 'oldest')
        ->assertJsonPath('data.articles.0.author.slug', 'azmat-nawaz')
        ->assertJsonPath('data.articles.0.author.hasProfile', true);

    Article::factory()->for($writer)->create(['title' => 'Breaking', 'slug' => 'breaking', 'published_at' => now()]);

    $this->getJson('/api/v1/writers/azmat-nawaz/articles?limit=2')
        ->assertOk()
        ->assertJsonCount(2, 'data.articles')
        ->assertJsonPath('data.total', 4)
        ->assertJsonPath('data.articles.0.slug', 'breaking');

    $this->getJson('/api/v1/writers/nobody/articles')->assertNotFound();
});

it('marks stories without an active author as having no profile page', function () {
    $inactive = Writer::factory()->create(['status' => 'Inactive']);
    Article::factory()->for($inactive)->create(['slug' => 'orphaned']);

    $this->getJson('/api/v1/articles/orphaned')->assertOk()->assertJsonPath('data.author.hasProfile', false);
    $this->getJson("/api/v1/writers/{$inactive->slug}/articles")->assertNotFound();
});

it('searches, filters and edits articles from the admin table', function () {
    Article::factory()->create(['title' => 'Alpha cup final']);
    $draft = Article::factory()->draft()->create(['title' => 'Beta preview']);
    signInForContent();

    $this->getJson('/api/v1/admin/articles?q=alpha')->assertOk()->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/admin/articles?tab=pending')->assertOk()->assertJsonPath('data.0.title', 'Beta preview');

    $this->putJson("/api/v1/admin/articles/{$draft->id}", ['title' => 'Beta preview', 'status' => 'Published'])->assertOk();
    expect($draft->refresh())->status->toBe('Published')->published_at->not->toBeNull();

    $this->putJson("/api/v1/admin/articles/{$draft->id}", ['title' => 'Beta preview', 'status' => 'Archived'])->assertOk();
    expect($draft->refresh()->published_at)->toBeNull();

    $this->deleteJson("/api/v1/admin/articles/{$draft->id}")->assertNoContent();
    $this->assertModelMissing($draft);
});

it('still reads naive publish dates as the site timezone for older clients', function () {
    config(['sportmonks.display_timezone' => 'Asia/Dhaka', 'app.timezone' => 'UTC']);
    $this->travelTo(now()->setTime(5, 40));
    signInForContent();

    // 11:30 in Dhaka is 05:30 UTC, ten minutes ago.
    $id = $this->postJson('/api/v1/admin/articles', ['title' => 'Typed in Dhaka time', 'status' => 'Published', 'publishAt' => now()->setTime(11, 30)->format('Y-m-d\TH:i')])
        ->assertCreated()
        ->json('data.id');

    expect(Article::query()->visible()->whereKey($id)->exists())->toBeTrue();
});

it('stores absolute ISO publish times from any editor timezone without shifting to Dhaka', function () {
    config(['sportmonks.display_timezone' => 'Asia/Dhaka', 'app.timezone' => 'UTC']);
    // 16:20 UTC — a USA Eastern (-05:00) editor who picks "11:10" local sends this ISO.
    $this->travelTo(now()->setTime(16, 20));
    signInForContent();

    $publishAt = now()->subMinutes(10)->setTimezone('America/New_York')->toIso8601String();

    $response = $this->postJson('/api/v1/admin/articles', [
        'title' => 'Posted from the US',
        'status' => 'Published',
        'publishAt' => $publishAt,
        'body' => 'Fresh from New York.',
    ])->assertCreated();

    $id = $response->json('data.id');
    $article = Article::query()->findOrFail($id);

    expect($article->published_at?->equalTo(now()->subMinutes(10)))->toBeTrue()
        ->and(Article::query()->visible()->whereKey($id)->exists())->toBeTrue();

    $adminPublishAt = $response->json('data.publishAt');
    expect($adminPublishAt)->not->toBeNull()
        ->and(abs(now()->subMinutes(10)->diffInSeconds(Date::parse($adminPublishAt))))->toBeLessThan(2);

    $publicPublishedAt = $this->getJson('/api/v1/articles/'.$article->slug)->assertOk()->json('data.publishedAt');
    expect(abs(now()->subMinutes(10)->diffInSeconds(Date::parse($publicPublishedAt))))->toBeLessThan(2);
});

it('publishes immediately when publication date is left empty, with UTC ISO close to now', function () {
    config(['sportmonks.display_timezone' => 'Asia/Dhaka', 'app.timezone' => 'UTC']);
    $this->travelTo(now()->setTime(14, 22, 30));
    signInForContent();

    $id = $this->postJson('/api/v1/admin/articles', [
        'title' => 'Just posted',
        'status' => 'Published',
        'publishAt' => '',
        'body' => 'Body of a fresh story.',
    ])->assertCreated()->json('data.id');

    $article = Article::query()->findOrFail($id);

    expect($article->publish_at)->toBeNull()
        ->and($article->published_at?->equalTo(now()))->toBeTrue();

    $publishedAt = $this->getJson('/api/v1/articles/'.$article->slug)->assertOk()->json('data.publishedAt');

    expect(abs(now()->diffInSeconds(Date::parse($publishedAt))))->toBeLessThan(2);
});

it('round-trips admin publishAt as UTC ISO so the local picker can reload it', function () {
    config(['app.timezone' => 'UTC']);
    $this->travelTo(now()->setTime(12, 0));
    signInForContent();

    $iso = now()->subHour()->toIso8601String();

    $publishAt = $this->postJson('/api/v1/admin/articles', [
        'title' => 'ISO round trip',
        'status' => 'Published',
        'publishAt' => $iso,
    ])->assertCreated()->json('data.publishAt');

    expect(Date::parse($publishAt)->equalTo(now()->subHour()))->toBeTrue();

    $again = $this->getJson('/api/v1/admin/articles/'.Article::query()->where('title', 'ISO round trip')->value('id'))
        ->assertOk()
        ->json('data.publishAt');

    expect(Date::parse($again)->equalTo(now()->subHour()))->toBeTrue();
});

it('hides a story dated in the future until that time, and publishes it when the date is cleared', function () {
    config(['sportmonks.display_timezone' => 'Asia/Dhaka']);
    $this->travelTo(now()->setTime(5, 40));
    signInForContent();

    $id = $this->postJson('/api/v1/admin/articles', ['title' => 'Later today', 'status' => 'Published', 'publishAt' => now()->setTime(16, 30)->format('Y-m-d\TH:i')])
        ->assertCreated()->json('data.id');
    expect(Article::query()->visible()->whereKey($id)->exists())->toBeFalse();

    $this->putJson("/api/v1/admin/articles/{$id}", ['title' => 'Later today', 'status' => 'Published', 'publishAt' => ''])->assertOk();
    expect(Article::query()->visible()->whereKey($id)->exists())->toBeTrue();
});

it('rejects an article with an unknown status', function () {
    signInForContent();

    $this->postJson('/api/v1/admin/articles', ['title' => 'X', 'status' => 'Live'])->assertUnprocessable()->assertJsonValidationErrors('status');
});

it('manages categories, authors and advertisements', function () {
    signInForContent();

    $category = $this->postJson('/api/v1/admin/categories', ['title' => 'Football', 'subtitle' => 'Beautiful game', 'status' => 'Active'])
        ->assertCreated()->json('data.id');
    $this->postJson('/api/v1/admin/categories', ['title' => 'Football', 'status' => 'Active'])->assertUnprocessable();
    $this->putJson("/api/v1/admin/categories/{$category}", ['title' => 'Soccer', 'status' => 'Archived'])->assertOk()->assertJsonPath('data.title', 'Soccer');

    $this->postJson('/api/v1/admin/writers', ['title' => 'Priya Nair', 'subtitle' => 'Analyst', 'owner' => 'Women\'s cricket', 'status' => 'Active', 'notes' => 'Bio text'])
        ->assertCreated()->assertJsonPath('data.notes', 'Bio text');
    expect(Writer::query()->first()->slug)->toBe('priya-nair');

    $this->postJson('/api/v1/admin/advertisements', ['title' => 'Summer campaign', 'owner' => 'home-top', 'subtitle' => 'Acme', 'status' => 'Active', 'adType' => 'image', 'image' => '/images/news/stadium-lights.jpg'])->assertCreated();
    expect(Advertisement::query()->count())->toBe(1);

    $this->deleteJson("/api/v1/admin/categories/{$category}")->assertNoContent();
});

it('lists in the footer only the active categories an administrator chose', function () {
    signInForContent();

    $this->getJson('/api/v1/categories/footer')->assertOk()->assertExactJson(['data' => []]);

    $analysis = $this->postJson('/api/v1/admin/categories', ['title' => 'Analysis', 'status' => 'Active', 'showInFooter' => true])
        ->assertCreated()->assertJsonPath('data.showInFooter', true)->json('data.id');
    $this->postJson('/api/v1/admin/categories', ['title' => 'Opinion', 'status' => 'Active'])
        ->assertCreated()->assertJsonPath('data.showInFooter', false);
    $this->postJson('/api/v1/admin/categories', ['title' => 'Old news', 'status' => 'Archived', 'showInFooter' => true])->assertCreated();
    $this->postJson('/api/v1/admin/categories', ['title' => 'Interviews', 'status' => 'Active', 'showInFooter' => '1'])->assertCreated();
    $this->postJson('/api/v1/admin/categories', ['title' => 'Womens cricket', 'status' => 'Active', 'showInFooter' => true])->assertCreated();

    // A chosen category with nothing published in it is not linked from the footer.
    Article::factory()->create(['category_id' => Category::query()->where('slug', 'womens-cricket')->value('id'), 'status' => 'Draft']);
    $this->getJson('/api/v1/categories/footer')->assertExactJson(['data' => []]);

    foreach (Category::query()->where('slug', '!=', 'womens-cricket')->pluck('id') as $id) {
        Article::factory()->create(['category_id' => $id]);
    }

    expect($this->getJson('/api/v1/categories/footer')->assertOk()->json('data'))
        ->toBe([['slug' => 'analysis', 'name' => 'Analysis'], ['slug' => 'interviews', 'name' => 'Interviews']]);

    $this->putJson("/api/v1/admin/categories/{$analysis}", ['title' => 'Analysis', 'status' => 'Active', 'showInFooter' => false])
        ->assertOk()->assertJsonPath('data.showInFooter', false);

    expect($this->getJson('/api/v1/categories/footer')->json('data.*.slug'))->toBe(['interviews']);
});

it('shows a thumbnail beside categories, authors and articles', function () {
    signInForContent();

    $category = Category::factory()->create();
    $writer = Writer::factory()->create(['avatar' => '/images/writers/nadia.jpg']);
    Article::factory()->create(['category_id' => $category->id, 'writer_id' => $writer->id, 'image' => 'https://cdn.example.com/cover.jpg', 'status' => 'Published']);

    $this->getJson('/api/v1/admin/categories')->assertOk()->assertJsonPath('data.0.thumbnail', 'https://cdn.example.com/cover.jpg');
    $this->getJson('/api/v1/admin/writers')->assertOk()->assertJsonPath('data.0.thumbnail', '/images/writers/nadia.jpg');
    $this->getJson('/api/v1/admin/articles')->assertOk()->assertJsonPath('data.0.thumbnail', 'https://cdn.example.com/cover.jpg');
});

it('saves a picture when creating categories and authors', function () {
    signInForContent();

    $category = $this->postJson('/api/v1/admin/categories', ['title' => 'Hockey', 'status' => 'Active', 'image' => 'https://cdn.example.com/hockey.jpg'])
        ->assertCreated()->assertJsonPath('data.image', 'https://cdn.example.com/hockey.jpg')->assertJsonPath('data.thumbnail', 'https://cdn.example.com/hockey.jpg')->json('data.id');
    $this->putJson("/api/v1/admin/categories/{$category}", ['title' => 'Hockey', 'status' => 'Active', 'image' => ''])->assertOk()->assertJsonPath('data.image', null);

    $this->postJson('/api/v1/admin/writers', ['title' => 'Sara Khan', 'status' => 'Active', 'image' => '/images/writers/sara.jpg'])
        ->assertCreated()->assertJsonPath('data.image', '/images/writers/sara.jpg')->assertJsonPath('data.thumbnail', '/images/writers/sara.jpg');
    expect(Writer::query()->where('name', 'Sara Khan')->value('avatar'))->toBe('/images/writers/sara.jpg');
});

it('uploads and deletes an image', function () {
    Storage::fake('public');
    signInForContent();

    $id = $this->postJson('/api/v1/admin/media', ['file' => UploadedFile::fake()->image('stadium night.jpg', 800, 600)])
        ->assertCreated()
        ->assertJsonPath('data.title', 'stadium night')
        ->json('data.id');

    $asset = MediaAsset::query()->findOrFail($id);
    Storage::disk('public')->assertExists($asset->path);
    expect($asset->url())->toEndWith('/storage/'.$asset->path);
    $this->getJson('/api/v1/admin/media')->assertOk()->assertJsonCount(1, 'data');

    $this->deleteJson("/api/v1/admin/media/{$id}")->assertNoContent();
    Storage::disk('public')->assertMissing($asset->path);
});

it('names an uploaded image with the title the editor typed', function () {
    Storage::fake('public');
    signInForContent();

    $this->postJson('/api/v1/admin/media', ['file' => UploadedFile::fake()->image('IMG_0001.png'), 'title' => 'Dhaka stadium at night'])
        ->assertCreated()
        ->assertJsonPath('data.title', 'Dhaka stadium at night');
});

it('adds an image by link, keeps its alt text and never touches storage for it', function () {
    Storage::fake('public');
    signInForContent();

    $created = $this->postJson('/api/v1/admin/media', ['url' => 'https://cdn.example.com/photos/final-night.jpg', 'alt' => 'Floodlit stadium'])
        ->assertCreated()
        ->assertJsonPath('data.title', 'final-night')
        ->assertJsonPath('data.url', 'https://cdn.example.com/photos/final-night.jpg')
        ->json('data');

    expect(MediaAsset::query()->findOrFail($created['id'])->alt_text)->toBe('Floodlit stadium');

    $this->postJson('/api/v1/admin/media', [])->assertUnprocessable();
    $this->deleteJson('/api/v1/admin/media/'.$created['id'])->assertNoContent();
});

it('rejects files that are not images', function () {
    Storage::fake('public');
    signInForContent();

    $this->postJson('/api/v1/admin/media', ['file' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf')])->assertUnprocessable();
    $this->postJson('/api/v1/admin/media', ['file' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')])->assertUnprocessable();
});

it('records dashboard actions in the activity log', function () {
    $admin = signInForContent();
    ActivityLog::record($admin, 'updated', 'settings', 'Website settings');

    $this->getJson('/api/v1/admin/activity-logs')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.owner', $admin->name)
        ->assertJsonPath('data.0.subtitle', 'updated settings');
});

it('leads the home page with a featured story and lists the newest others beside it', function () {
    $category = Category::factory()->create();
    $writer = Writer::factory()->create();
    $story = fn (string $slug, string $published, bool $featured = false) => Article::factory()->for($category)->for($writer)->create([
        'slug' => $slug,
        'is_featured' => $featured,
        'status' => Article::PUBLISHED,
        'published_at' => $published,
    ]);

    $story('old-featured', '2026-11-01 09:00:00', true);
    $story('oldest', '2026-11-02 09:00:00');
    $story('newer', '2026-11-20 09:00:00');
    $story('newest', '2026-11-30 09:00:00');

    $response = $this->getJson('/api/v1/articles/featured')->assertOk()->assertJsonPath('data.lead.slug', 'old-featured');

    expect(collect($response->json('data.side'))->pluck('slug')->all())->toBe(['newest', 'newer', 'oldest']);
});
