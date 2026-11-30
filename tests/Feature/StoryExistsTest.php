<?php

use App\Models\Article;

it('says a story readers can see exists, without counting a view', function () {
    $story = Article::factory()->create(['slug' => 'final-over-thriller', 'status' => Article::PUBLISHED, 'published_at' => now()->subHour(), 'views' => 7]);

    $this->getJson('/api/v1/articles/final-over-thriller/exists')
        ->assertOk()
        ->assertExactJson(['data' => ['exists' => true]]);

    expect($story->fresh()->views)->toEqual(7);
});

it('says there is no story where readers can see none', function (array $attributes) {
    Article::factory()->create(['slug' => 'hidden-story', 'status' => Article::PUBLISHED, 'published_at' => now()->subHour(), ...$attributes]);

    $this->getJson('/api/v1/articles/hidden-story/exists')
        ->assertOk()
        ->assertExactJson(['data' => ['exists' => false]]);
})->with([
    'a draft' => [['status' => Article::DRAFT]],
    'a story dated in the future' => [['published_at' => '2099-01-01 00:00:00']],
    'a sample story' => [['notes' => Article::SAMPLE_NOTE]],
    'another address' => [['slug' => 'something-else']],
]);
