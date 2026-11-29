<?php

use App\Models\Article;
use App\Models\Writer;

it('sends the photo of the author with the story', function () {
    $writer = Writer::factory()->create(['avatar' => 'https://api.example.com/storage/media/azmat.jpg']);
    Article::factory()->for($writer)->create(['slug' => 'with-photo']);

    $this->getJson('/api/v1/articles/with-photo')
        ->assertOk()
        ->assertJsonPath('data.author.avatar', 'https://api.example.com/storage/media/azmat.jpg');
});

it('sends no photo for an author who has none', function (?string $avatar) {
    $writer = Writer::factory()->create(['avatar' => $avatar]);
    Article::factory()->for($writer)->create(['slug' => 'no-photo']);

    $this->getJson('/api/v1/articles/no-photo')->assertOk()->assertJsonPath('data.author.avatar', null);
})->with(['not set' => [null], 'empty' => ['']]);

it('sends no photo for a story without an author', function () {
    Article::factory()->create(['slug' => 'desk-story', 'writer_id' => null]);

    $this->getJson('/api/v1/articles/desk-story')
        ->assertOk()
        ->assertJsonPath('data.author.name', 'TMN Sport Desk')
        ->assertJsonPath('data.author.avatar', null);
});
