<?php

use App\Models\Fixture;
use App\Models\League;
use App\Models\Player;
use App\Models\Team;
use App\Models\Writer;

it('says a page that exists is there', function (string $type, Closure $make) {
    $make();

    $this->getJson("/api/v1/exists/{$type}/the-slug")
        ->assertOk()
        ->assertExactJson(['data' => ['exists' => true]]);
})->with([
    'a match' => ['matches', fn () => Fixture::factory()->create(['slug' => 'the-slug'])],
    'a player' => ['players', fn () => Player::factory()->withCareer()->create(['slug' => 'the-slug'])],
    'a team' => ['teams', fn () => Team::factory()->create(['slug' => 'the-slug'])],
    'a series' => ['series', fn () => League::factory()->create(['slug' => 'the-slug'])],
    'a writer' => ['writers', fn () => Writer::factory()->create(['slug' => 'the-slug', 'status' => 'Active'])],
]);

it('says a page that does not exist is not there', function (string $type) {
    $this->getJson("/api/v1/exists/{$type}/no-such-page")
        ->assertOk()
        ->assertExactJson(['data' => ['exists' => false]]);
})->with(['matches', 'players', 'teams', 'series', 'writers']);

it('does not count a writer who is not active', function () {
    Writer::factory()->create(['slug' => 'the-slug', 'status' => 'Inactive']);

    $this->getJson('/api/v1/exists/writers/the-slug')->assertJsonPath('data.exists', false);
});

it('answers 404 for a kind of page it does not know', function () {
    $this->getJson('/api/v1/exists/podcasts/the-slug')->assertNotFound();
});
