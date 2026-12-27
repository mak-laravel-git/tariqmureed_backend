<?php

use App\Models\Article;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Standing;
use App\Models\Team;
use App\Support\SeriesProfiles;

it('writes the background of a known competition and adds what the season data says', function () {
    $league = League::factory()->create(['id' => 7, 'slug' => 'big-bash-league', 'name' => 'Big Bash League', 'category' => 'Domestic', 'format' => 'T20']);
    $sixers = Team::factory()->create(['id' => 1, 'name' => 'Sydney Sixers', 'slug' => 'sydney-sixers']);
    $thunder = Team::factory()->create(['id' => 2, 'name' => 'Sydney Thunder', 'slug' => 'sydney-thunder']);
    Fixture::factory()->create(['league_id' => 7, 'local_team_id' => 1, 'visitor_team_id' => 2, 'starting_at' => now()->addDays(3)]);
    Standing::factory()->create(['league_id' => 7, 'team_id' => 1, 'season_id' => 9, 'position' => 1, 'played' => 4, 'won' => 3, 'points' => 6]);
    $league->update(['current_season_id' => 9]);

    $series = $this->getJson('/api/v1/series/big-bash-league')->assertOk()->json('data');

    expect($series['overview'])->toContain('Australia\'s Twenty20 franchise competition')
        ->and($series['overview'])->toContain('has 1 match between 2 teams')
        ->and($series['overview'])->toContain('Sydney Sixers top the points table with 6 points from 4 matches')
        ->and($series['region'])->toBe('Franchise T20 Leagues')
        ->and(collect($series['facts'])->pluck('value', 'label')->all())->toMatchArray(['Matches in the season' => '1', 'Teams' => '2', 'Matches played' => '0']);
});

it('gives a competition without a written background a season summary instead of filler', function () {
    League::factory()->create(['id' => 8, 'slug' => 'club-cup', 'name' => 'Club Cup', 'category' => 'Domestic']);
    Fixture::factory()->create(['league_id' => 8, 'starting_at' => now()->addDay()]);

    $overview = $this->getJson('/api/v1/series/club-cup')->assertOk()->json('data.overview');

    expect($overview)->toStartWith('The latest season of the Club Cup has 1 match')
        ->and($overview)->not->toContain('Follow every fixture');
});

it('lists the published stories that name the competition and skips drafts and generic names', function () {
    League::factory()->create(['id' => 7, 'slug' => 'sa20', 'name' => 'SA20', 'category' => 'Domestic']);
    League::factory()->create(['id' => 8, 'slug' => 'test-series', 'name' => 'Test Series', 'category' => 'International']);
    Fixture::factory()->create(['league_id' => 7, 'starting_at' => now()->addDay()]);
    Fixture::factory()->create(['league_id' => 8, 'starting_at' => now()->addDay()]);

    Article::factory()->create(['title' => 'SA20 final set for Johannesburg', 'status' => Article::PUBLISHED, 'published_at' => now()->subHour()]);
    Article::factory()->create(['title' => 'SA20 draft story', 'status' => Article::DRAFT]);
    Article::factory()->create(['title' => 'A Test Series preview', 'status' => Article::PUBLISHED, 'published_at' => now()->subHour()]);

    $this->getJson('/api/v1/series/sa20')->assertOk()
        ->assertJsonCount(1, 'data.news')
        ->assertJsonPath('data.news.0.title', 'SA20 final set for Johannesburg');

    $this->getJson('/api/v1/series/test-series')->assertOk()->assertJsonCount(0, 'data.news');
});

it('links to other competitions in the same group', function () {
    League::factory()->create(['id' => 7, 'slug' => 'sa20', 'name' => 'SA20']);
    League::factory()->create(['id' => 8, 'slug' => 'international-league-t20', 'name' => 'International League T20']);
    League::factory()->create(['id' => 9, 'slug' => 'ranji-trophy', 'name' => 'Ranji Trophy']);

    foreach ([7, 8, 9] as $id) {
        Fixture::factory()->create(['league_id' => $id, 'starting_at' => now()->addDay()]);
    }

    expect($this->getJson('/api/v1/series/sa20')->assertOk()->json('data.related.*.slug'))->toBe(['international-league-t20']);
});

it('lists every competition with matches under one menu group, hidden ones included', function () {
    League::factory()->create(['id' => 1, 'slug' => 'ranji-trophy', 'name' => 'Ranji Trophy', 'category' => 'Domestic', 'is_featured' => false]);
    League::factory()->create(['id' => 2, 'slug' => 'icc-mens-cricket-world-cup', 'name' => 'ICC Men\'s Cricket World Cup', 'category' => 'Domestic']);
    League::factory()->create(['id' => 3, 'slug' => 'womens-ashes', 'name' => 'Women\'s Ashes', 'category' => 'International']);
    League::factory()->create(['id' => 4, 'slug' => 'empty-cup', 'name' => 'Empty Cup']);

    foreach ([1, 2, 3] as $id) {
        Fixture::factory()->create(['league_id' => $id, 'starting_at' => now()->addDay()]);
    }

    $directory = $this->getJson('/api/v1/series?scope=all')->assertOk()->json('data');

    expect(collect($directory['groups'])->pluck('name')->all())->toBe(['International Cricket', 'Franchise T20 Leagues', 'Domestic Cricket', "Women's Cricket", 'ICC Tournaments'])
        ->and(collect($directory['items'])->pluck('group', 'slug')->all())->toBe(['ranji-trophy' => 'domestic', 'womens-ashes' => 'women', 'icc-mens-cricket-world-cup' => 'icc'])
        ->and(collect($directory['items'])->pluck('slug')->contains('empty-cup'))->toBeFalse();
});

it('sorts an unlisted competition by its name and the international or domestic tag', function () {
    expect(SeriesProfiles::group(new League(['slug' => 'x-women-cup', 'name' => 'X Women Cup', 'category' => 'Domestic'])))->toBe(SeriesProfiles::WOMEN)
        ->and(SeriesProfiles::group(new League(['slug' => 'icc-x', 'name' => 'ICC X Trophy', 'category' => 'Domestic'])))->toBe(SeriesProfiles::ICC)
        ->and(SeriesProfiles::group(new League(['slug' => 'tour', 'name' => 'A Tour', 'category' => 'International'])))->toBe(SeriesProfiles::INTERNATIONAL)
        ->and(SeriesProfiles::group(new League(['slug' => 'club', 'name' => 'A Club Cup', 'category' => 'Domestic'])))->toBe(SeriesProfiles::DOMESTIC);
});

it('keeps a competition with almost nothing to show out of search results and the sitemap', function () {
    $thin = League::factory()->create(['id' => 1, 'slug' => 'one-off-cup', 'name' => 'One Off Cup']);
    $full = League::factory()->create(['id' => 2, 'slug' => 'full-cup', 'name' => 'Full Cup']);
    $table = League::factory()->create(['id' => 3, 'slug' => 'table-cup', 'name' => 'Table Cup']);
    $reported = League::factory()->create(['id' => 4, 'slug' => 'reported-cup', 'name' => 'Reported Cup']);

    Fixture::factory()->create(['league_id' => $thin->id, 'starting_at' => now()->addDay()]);
    Fixture::factory()->count(3)->create(['league_id' => $full->id, 'starting_at' => now()->addDay()]);
    Fixture::factory()->create(['league_id' => $table->id, 'starting_at' => now()->addDay()]);
    Standing::factory()->create(['league_id' => $table->id, 'season_id' => 1]);
    Fixture::factory()->create(['league_id' => $reported->id, 'starting_at' => now()->addDay()]);
    Article::factory()->create(['title' => 'Reported Cup opens', 'status' => Article::PUBLISHED, 'published_at' => now()->subHour()]);

    $this->getJson('/api/v1/series/one-off-cup')->assertOk()->assertJsonPath('data.indexable', false);
    $this->getJson('/api/v1/series/full-cup')->assertOk()->assertJsonPath('data.indexable', true);

    expect($this->getJson('/api/v1/sitemap')->assertOk()->json('data.series'))->toBe(['full-cup', 'reported-cup', 'table-cup']);
});
