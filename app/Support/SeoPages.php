<?php

namespace App\Support;

use App\Models\SeoPage;

/**
 * The website pages whose search and share text can be edited in the admin SEO screen.
 *
 * The default title and description are the ones the website already uses (kept in step with each page's
 * metadata in the Next.js app), shown in the editor as the starting text.
 */
final class SeoPages
{
    /**
     * @return array<string, array{label: string, title: string, description: string}>
     */
    public static function catalog(): array
    {
        return [
            '/' => ['label' => 'Home', 'title' => 'TMN Sport — Live cricket scores, news, stats and video', 'description' => 'Live cricket scores, breaking news, analysis, statistics and video from every major international and franchise competition.'],
            '/news' => ['label' => 'News', 'title' => 'Latest Cricket News and Analysis', 'description' => 'Latest cricket news from TMN Sport: breaking stories, match reports, sharp analysis and original reporting from across the world of cricket.'],
            '/live-scores' => ['label' => 'Live Scores', 'title' => 'Live Cricket Scores and Scorecards', 'description' => 'Follow live cricket scores on TMN Sport with ball-by-ball updates, full scorecards and match status from international and domestic games.'],
            '/schedule' => ['label' => 'Match Schedule', 'title' => 'Cricket Match Schedule and Fixtures', 'description' => 'Upcoming cricket fixtures with start times, venues and tournaments, so you can plan which international and domestic matches to follow.'],
            '/series' => ['label' => 'Series & Tournaments', 'title' => 'Cricket Series and Tournaments', 'description' => 'Explore current, upcoming and recently completed cricket series and tournaments, with fixtures, results, points tables and statistics.'],
            '/teams' => ['label' => 'Teams', 'title' => 'Cricket Teams, Squads and Fixtures', 'description' => 'Browse national cricket teams and domestic clubs on TMN Sport, with their squads, featured players, upcoming fixtures and match results.'],
            '/players' => ['label' => 'Players', 'title' => 'Cricket Players: Profiles and Stats', 'description' => 'Search cricket player profiles on TMN Sport, with career batting and bowling statistics by format, team and role details and player news.'],
            '/rankings' => ['label' => 'Rankings', 'title' => 'Cricket Team and Player Rankings', 'description' => 'Official cricket team rankings in Tests, ODIs and T20Is on TMN Sport, with the leading batters and bowlers of every national team.'],
            '/stats' => ['label' => 'Stats', 'title' => 'Cricket Statistics and Leaderboards', 'description' => 'Cricket batting and bowling statistics on TMN Sport: leaderboards by player, team and tournament in Test, ODI, T20I and T20 cricket.'],
            '/records' => ['label' => 'Records', 'title' => 'Cricket Records: Batting and Bowling', 'description' => 'Landmark cricket records on TMN Sport, covering batting, bowling, team and tournament performances in Test, ODI, T20I and T20 matches.'],
            '/videos' => ['label' => 'Videos', 'title' => 'Cricket Videos and Highlights', 'description' => 'Cricket videos on TMN Sport: match highlights, interviews, analysis and original features from international and domestic competitions.'],
        ];
    }

    /**
     * What the website should use for every page: the catalogue text with the admin's edits on top.
     *
     * @return array<string, array{title: string, description: string, image: string, noindex: bool}>
     */
    public static function resolved(): array
    {
        $saved = SeoPage::query()->get()->keyBy('path');
        $pages = [];

        foreach (self::catalog() as $path => $page) {
            $row = $saved->get($path);

            $pages[$path] = [
                'title' => filled($row?->title) ? (string) $row->title : $page['title'],
                'description' => filled($row?->description) ? (string) $row->description : $page['description'],
                'image' => (string) ($row?->image ?? ''),
                'noindex' => (bool) ($row?->noindex ?? false),
            ];
        }

        return $pages;
    }
}
