<?php

use App\Enums\RoleEnum;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function signInForLiveCentre(RoleEnum $role = RoleEnum::ADMIN): void
{
    $user = User::factory()->create();
    $user->assignRole($role->value);
    Sanctum::actingAs($user);
}

function priorityLeague(int $id, string $name, string $category = 'Domestic'): League
{
    return League::factory()->create(['id' => $id, 'name' => $name, 'category' => $category, 'format' => 'T20']);
}

/** A match of the league starting so many hours from now (negative: in the past). */
function priorityMatch(string $slug, League $league, int $hours, string $status = 'NS'): Fixture
{
    return Fixture::factory()->create(['slug' => $slug, 'league_id' => $league->id, 'status' => $status, 'starting_at' => now()->addHours($hours)]);
}

/**
 * @return array<int, string>
 */
function prioritySlugs(string $query): array
{
    return test()->getJson("/api/v1/matches?{$query}")->assertOk()->json('data.*.slug');
}

it('lists upcoming matches by date and time, whatever their competition', function () {
    $international = priorityLeague(1, 'One Day International', 'International');
    $league = priorityLeague(2, 'Big Bash League');
    priorityMatch('country-in-two-days', $international, 48);
    priorityMatch('league-tomorrow', $league, 26);
    priorityMatch('country-next-month', $international, 24 * 30);
    priorityMatch('league-today', $league, 2);
    $expected = ['league-today', 'league-tomorrow', 'country-in-two-days', 'country-next-month'];

    expect(prioritySlugs('state=upcoming'))->toBe($expected)
        ->and(prioritySlugs('state=upcoming&order=priority'))->toBe($expected);
});

it('puts international results of the past week before newer league results', function () {
    $international = priorityLeague(1, 'One Day International', 'International');
    $league = priorityLeague(2, 'Big Bash League');
    priorityMatch('league-today', $league, -3, 'Finished');
    priorityMatch('country-older', $international, -72, 'Finished');
    priorityMatch('country-newer', $international, -48, 'Finished');

    expect(prioritySlugs('state=result&order=priority'))->toBe(['country-newer', 'country-older', 'league-today'])
        ->and(prioritySlugs('state=result&order=priority&limit=1'))->toBe(['country-newer']);
});

it('leaves results older than a week in order of time, after the recent ones', function () {
    $international = priorityLeague(1, 'One Day International', 'International');
    $league = priorityLeague(2, 'Big Bash League');
    priorityMatch('country-last-month', $international, -24 * 30, 'Finished');
    priorityMatch('league-ten-days-ago', $league, -24 * 10, 'Finished');
    priorityMatch('league-today', $league, -3, 'Finished');

    expect(prioritySlugs('state=result&order=priority'))->toBe(['league-today', 'league-ten-days-ago', 'country-last-month'])
        ->and(prioritySlugs('state=result&order=priority&limit=2'))->toBe(['league-today', 'league-ten-days-ago']);
});

it('puts international matches first among the live ones', function () {
    $international = priorityLeague(1, 'Test Championship', 'International');
    $league = priorityLeague(2, 'Big Bash League');
    priorityMatch('league-live', $league, -5, '1st Innings');
    priorityMatch('country-live', $international, -1, '2nd Innings');

    expect(prioritySlugs('state=live&order=priority'))->toBe(['country-live', 'league-live']);
});

it('puts the matches being played before those paused for a break', function (string $break) {
    $international = priorityLeague(1, 'Test Championship', 'International');
    $league = priorityLeague(2, 'Big Bash League');
    priorityMatch('country-paused', $international, -5, $break);
    priorityMatch('league-paused', $league, -6, $break);
    priorityMatch('league-playing', $league, -1, '1st Innings');
    priorityMatch('country-playing', $international, -2, '3rd Innings');

    expect(prioritySlugs('state=live&order=priority'))
        ->toBe(['country-playing', 'league-playing', 'country-paused', 'league-paused']);
})->with(['Innings Break', 'Tea Break', 'Lunch', 'Dinner', 'Int.', 'Stump Day 2']);

it('puts the matches arranged in the dashboard first among the live ones', function () {
    signInForLiveCentre();
    $international = priorityLeague(1, 'One Day International', 'International');
    $league = priorityLeague(2, 'Big Bash League');
    priorityMatch('country', $international, -4, '1st Innings');
    priorityMatch('league-other', $league, -3, '1st Innings');
    $second = priorityMatch('league-second', $league, -2, '1st Innings');
    $first = priorityMatch('league-first', $league, -1, '2nd Innings');

    $this->putJson('/api/v1/admin/live-centre', ['matches' => [$first->id, $second->id]])
        ->assertOk()
        ->assertJsonPath('data.selected.0.id', (string) $first->id)
        ->assertJsonPath('data.selected.1.id', (string) $second->id);

    expect(prioritySlugs('state=live&order=priority'))->toBe(['league-first', 'league-second', 'country', 'league-other']);

    $this->assertDatabaseHas('activity_logs', ['subject' => 'matches', 'target' => 'Live Match Center order']);
});

it('moves an arranged match down while it is on a break and back when play resumes', function () {
    signInForLiveCentre();
    $league = priorityLeague(2, 'Big Bash League');
    $arranged = priorityMatch('arranged', $league, -1, 'Lunch');
    priorityMatch('other-paused', $league, -5, 'Lunch');
    priorityMatch('playing', $league, -2, '1st Innings');
    $this->putJson('/api/v1/admin/live-centre', ['matches' => [$arranged->id]])->assertOk();

    expect(prioritySlugs('state=live&order=priority'))->toBe(['playing', 'arranged', 'other-paused']);

    $arranged->update(['status' => '2nd Innings']);

    expect(prioritySlugs('state=live&order=priority'))->toBe(['arranged', 'playing', 'other-paused']);
});

it('leaves results and the plain live list out of the arrangement', function () {
    signInForLiveCentre();
    $international = priorityLeague(1, 'One Day International', 'International');
    $league = priorityLeague(2, 'Big Bash League');
    $result = priorityMatch('league-result', $league, -3, 'Finished');
    priorityMatch('country-result', $international, -48, 'Finished');
    priorityMatch('older-live', $league, -5, '1st Innings');
    $live = priorityMatch('newer-live', $league, -1, '1st Innings');
    $this->putJson('/api/v1/admin/live-centre', ['matches' => [$result->id, $live->id]])->assertOk();

    expect(prioritySlugs('state=result&order=priority'))->toBe(['country-result', 'league-result'])
        ->and(prioritySlugs('state=live'))->toBe(['older-live', 'newer-live']);
});

it('keeps the other lists in order of time', function () {
    $international = priorityLeague(1, 'One Day International', 'International');
    $league = priorityLeague(2, 'Big Bash League');
    priorityMatch('league-today', $league, -3, 'Finished');
    priorityMatch('country-older', $international, -48, 'Finished');

    expect(prioritySlugs('state=result'))->toBe(['league-today', 'country-older']);
});

it('lists only the matches in play for arranging', function () {
    signInForLiveCentre();
    $league = priorityLeague(2, 'Big Bash League');
    $india = Team::factory()->create(['name' => 'India']);
    $england = Team::factory()->create(['name' => 'England']);
    $paused = priorityMatch('paused', $league, -5, 'Tea Break');
    $playing = priorityMatch('playing', $league, -1, '1st Innings');
    $playing->update(['local_team_id' => $india->id, 'visitor_team_id' => $england->id]);
    priorityMatch('to-come', $league, 3);
    priorityMatch('over', $league, -8, 'Finished');

    $data = $this->getJson('/api/v1/admin/live-centre')->assertOk()->json('data');

    expect($data['selected'])->toBe([])
        ->and(array_column($data['available'], 'id'))->toBe([(string) $playing->id, (string) $paused->id])
        ->and($data['available'][0])->toBe(['id' => (string) $playing->id, 'name' => 'India v England', 'detail' => 'Big Bash League · T20I', 'status' => '1st Innings', 'paused' => false, 'international' => false])
        ->and($data['available'][1]['paused'])->toBeTrue();
});

it('drops a match that is over from the arranged list', function () {
    signInForLiveCentre();
    $league = priorityLeague(2, 'Big Bash League');
    $match = priorityMatch('ending', $league, -3, '2nd Innings');
    $this->putJson('/api/v1/admin/live-centre', ['matches' => [$match->id]])->assertOk();
    $match->update(['status' => 'Finished']);

    $this->getJson('/api/v1/admin/live-centre')->assertOk()->assertJsonPath('data.selected', [])->assertJsonPath('data.available', []);
});

it('goes back to internationals first when the list is emptied', function () {
    signInForLiveCentre();
    $international = priorityLeague(1, 'One Day International', 'International');
    $league = priorityLeague(2, 'Big Bash League');
    $pinned = priorityMatch('league', $league, -1, '1st Innings');
    priorityMatch('country', $international, -2, '1st Innings');

    $this->putJson('/api/v1/admin/live-centre', ['matches' => [$pinned->id]])->assertOk();
    $this->putJson('/api/v1/admin/live-centre', ['matches' => []])->assertOk()->assertJsonPath('data.selected', []);

    expect(prioritySlugs('state=live&order=priority'))->toBe(['country', 'league']);
});

it('rejects an unusable list of matches', function (array $payload, string $field) {
    signInForLiveCentre();
    Fixture::factory()->create(['id' => 1]);

    $this->putJson('/api/v1/admin/live-centre', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'no list' => [[], 'matches'],
    'a repeated match' => [['matches' => [1, 1]], 'matches.0'],
    'an unknown match' => [['matches' => [99]], 'matches.0'],
]);

it('needs the website settings permission to arrange matches', function () {
    signInForLiveCentre(RoleEnum::USER);

    $this->getJson('/api/v1/admin/live-centre')->assertForbidden();
    $this->putJson('/api/v1/admin/live-centre', ['matches' => []])->assertForbidden();
});
