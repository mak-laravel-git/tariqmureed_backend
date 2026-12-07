<?php

use App\Enums\RoleEnum;
use App\Models\Article;
use App\Models\MediaAsset;
use App\Models\User;
use App\Support\ArticleBody;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function signInForArticleMedia(RoleEnum $role = RoleEnum::ADMIN): void
{
    $user = User::factory()->create();
    $user->assignRole($role->value);
    Sanctum::actingAs($user);
}

it('places a picture where the story says', function (string $options, string $align, string $size) {
    expect(ArticleBody::blocks("![Ground](https://cdn.example.com/ground.jpg){$options}")[0])
        ->toBe(['type' => 'image', 'text' => 'Ground', 'src' => 'https://cdn.example.com/ground.jpg', 'align' => $align, 'size' => $size]);
})->with([
    'nothing said' => ['', 'center', 'full'],
    'left and small' => ['{align=left size=small}', 'left', 'small'],
    'right, size not said' => ['{align=right}', 'right', 'full'],
    'unknown values' => ['{align=top size=huge}', 'center', 'full'],
    'empty braces' => ['{}', 'center', 'full'],
]);

it('crops a video to the chosen shape and focus', function (string $options, array $expected) {
    $block = ArticleBody::blocks("[video](https://api.example.com/storage/media/videos/six.mp4){$options}")[0];

    expect($block)->toBe(['type' => 'video', 'text' => 'Video', 'src' => 'https://api.example.com/storage/media/videos/six.mp4', ...$expected]);
})->with([
    'no crop' => ['{align=left size=medium}', ['align' => 'left', 'size' => 'medium']],
    'a shape and a focus' => ['{align=center size=full ratio=9:16 focus=20,80}', ['align' => 'center', 'size' => 'full', 'ratio' => '9:16', 'focus' => ['x' => 20, 'y' => 80]]],
    'a shape without a focus' => ['{ratio=1:1}', ['align' => 'center', 'size' => 'full', 'ratio' => '1:1', 'focus' => ['x' => 50, 'y' => 50]]],
    'a focus outside the picture' => ['{ratio=4:3 focus=250,0}', ['align' => 'center', 'size' => 'full', 'ratio' => '4:3', 'focus' => ['x' => 100, 'y' => 0]]],
    'an unknown shape' => ['{ratio=7:5 focus=10,10}', ['align' => 'center', 'size' => 'full']],
]);

it('reads the credit of a picture and the caption and credit of a video', function (string $line, array $expected) {
    expect(ArticleBody::blocks($line)[0])->toMatchArray($expected);
})->with([
    'a picture credit with spaces' => ['![Ground](https://cdn.example.com/g.jpg){credit="Photo: TMN Sport" align=left}', ['text' => 'Ground', 'credit' => 'Photo: TMN Sport', 'align' => 'left']],
    'a video caption and credit' => ['[video](https://www.youtube.com/watch?v=abc){caption="The last over" credit="TMN Sport"}', ['caption' => 'The last over', 'credit' => 'TMN Sport']],
    'a credit without quotes' => ['![Ground](https://cdn.example.com/g.jpg){credit=Reuters}', ['credit' => 'Reuters']],
]);

it('leaves out a credit or caption that is empty or not meant for that block', function () {
    expect(ArticleBody::blocks('![Ground](https://cdn.example.com/g.jpg){caption="Not here" credit=""}')[0])
        ->toBe(['type' => 'image', 'text' => 'Ground', 'src' => 'https://cdn.example.com/g.jpg', 'align' => 'center', 'size' => 'full'])
        ->and(ArticleBody::blocks('[video](https://www.youtube.com/watch?v=abc)')[0])
        ->not->toHaveKeys(['caption', 'credit']);
});

it('leaves pictures and videos out of the excerpt and the reading time', function () {
    Article::factory()->create([
        'slug' => 'with-media',
        'summary' => null,
        'body' => "![A very long description of the ground](https://cdn.example.com/ground.jpg){align=left size=small}\n\nBangladesh won.\n\n[video](https://www.youtube.com/watch?v=abc){align=right}",
    ]);

    $this->getJson('/api/v1/articles/with-media')
        ->assertOk()
        ->assertJsonPath('data.excerpt', 'Bangladesh won.')
        ->assertJsonPath('data.blocks.0.align', 'left')
        ->assertJsonPath('data.blocks.2.align', 'right');
});

it('previews the story text as the website draws it, without saving anything', function () {
    signInForArticleMedia();

    $this->postJson('/api/v1/admin/articles/preview', ['body' => "## Day one\n\n![Ground](/images/ground.jpg){align=right size=medium}"])
        ->assertOk()
        ->assertExactJson(['data' => [
            ['type' => 'heading', 'text' => 'Day one'],
            ['type' => 'image', 'text' => 'Ground', 'src' => '/images/ground.jpg', 'align' => 'right', 'size' => 'medium'],
        ]]);

    $this->postJson('/api/v1/admin/articles/preview', ['body' => ''])->assertOk()->assertExactJson(['data' => []]);
    expect(Article::query()->count())->toBe(0);
});

it('lets only someone who may write or edit stories preview them', function () {
    signInForArticleMedia(RoleEnum::USER);

    $this->postJson('/api/v1/admin/articles/preview', ['body' => 'Text'])->assertForbidden();
});

it('uploads a video and lists it apart from the images', function () {
    Storage::fake('public');
    signInForArticleMedia();
    $image = MediaAsset::factory()->create();

    $video = $this->postJson('/api/v1/admin/media', ['file' => UploadedFile::fake()->create('Last over.mp4', 2048, 'video/mp4')])
        ->assertCreated()
        ->assertJsonPath('data.type', 'video')
        ->assertJsonPath('data.title', 'Last over')
        ->json('data');

    $path = MediaAsset::query()->findOrFail($video['id'])->path;
    Storage::disk('public')->assertExists($path);
    expect($path)->toStartWith('media/videos/');

    $this->getJson('/api/v1/admin/media')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', (string) $image->id)->assertJsonPath('data.0.type', 'image');
    $this->getJson('/api/v1/admin/media?type=video')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $video['id']);

    $this->postJson("/api/v1/admin/media/{$video['id']}/crop", ['x' => 0, 'y' => 0, 'width' => 20, 'height' => 20])->assertUnprocessable();
    $this->deleteJson("/api/v1/admin/media/{$video['id']}")->assertNoContent();
    Storage::disk('public')->assertMissing($path);
});

it('accepts videos up to 100 MB in MP4, WebM, MOV or M4V only', function (string $name, int $kilobytes, string $mime, int $status) {
    Storage::fake('public');
    signInForArticleMedia();

    $this->postJson('/api/v1/admin/media', ['file' => UploadedFile::fake()->create($name, $kilobytes, $mime)])->assertStatus($status);
})->with([
    'a WebM file' => ['clip.webm', 500, 'video/webm', 201],
    'exactly 100 MB' => ['long.mp4', 102400, 'video/mp4', 201],
    'over 100 MB' => ['longer.mp4', 102401, 'video/mp4', 422],
    'an AVI file' => ['old.avi', 500, 'video/x-msvideo', 422],
    'an image over 10 MB' => ['huge.jpg', 10241, 'image/jpeg', 422],
]);

it('answers a broken video file with the rules for videos', function () {
    Storage::fake('public');
    signInForArticleMedia();

    $this->postJson('/api/v1/admin/media', ['file' => UploadedFile::fake()->create('broken.mp4', 1, 'text/plain')])
        ->assertUnprocessable()
        ->assertJsonPath('errors.file.0', 'Videos must be MP4, WebM, MOV or M4V files.');
});

it('keeps signs the editor marked as plain text', function () {
    $blocks = ArticleBody::blocks("\# Not a heading\n\n| Bowler | Figures \| overs |\n| --- | --- |\n| Taskin | 4 \| 10 |");

    expect($blocks[0])->toBe(['type' => 'lead', 'text' => '\# Not a heading'])
        ->and($blocks[1]['rows'])->toBe([['Bowler', 'Figures \| overs'], ['Taskin', '4 \| 10']])
        ->and(ArticleBody::text('\# Not a heading, 5 \* 3'))->toBe('# Not a heading, 5 * 3');
});
