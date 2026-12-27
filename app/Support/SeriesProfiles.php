<?php

namespace App\Support;

use App\Models\League;

/**
 * What the website says about a competition beyond its fixtures: where it belongs in the menus and a short, factual
 * background. Only long-settled facts are written here (who runs it, since when, in what format). Anything that changes
 * from season to season, such as the teams or the dates, is read from the match data instead.
 */
final class SeriesProfiles
{
    public const INTERNATIONAL = 'international';

    public const FRANCHISE = 'franchise';

    public const DOMESTIC = 'domestic';

    public const WOMEN = 'women';

    public const ICC = 'icc';

    /**
     * The menu groups in the order the website lists them.
     *
     * @return array<string, string>
     */
    public static function groups(): array
    {
        return [
            self::INTERNATIONAL => 'International Cricket',
            self::FRANCHISE => 'Franchise T20 Leagues',
            self::DOMESTIC => 'Domestic Cricket',
            self::WOMEN => "Women's Cricket",
            self::ICC => 'ICC Tournaments',
        ];
    }

    /**
     * The one group a competition is listed under. ICC events come first, then women's competitions, then the named
     * franchise leagues; the rest follow the international or domestic tag the data feed gave them.
     */
    public static function group(League $league): string
    {
        $profile = self::PROFILES[$league->slug] ?? null;

        if ($profile !== null && isset($profile['group'])) {
            return $profile['group'];
        }

        if (preg_match('/\bICC\b/i', $league->name) === 1) {
            return self::ICC;
        }

        if (preg_match('/\bwomen|\bwpl\b|\(w\)|\bw\b$/i', $league->name) === 1) {
            return self::WOMEN;
        }

        return strcasecmp((string) $league->category, 'International') === 0 ? self::INTERNATIONAL : self::DOMESTIC;
    }

    public static function groupName(League $league): string
    {
        return self::groups()[self::group($league)];
    }

    /**
     * The written background of a competition, or null when none has been written yet.
     */
    public static function about(League $league): ?string
    {
        return self::PROFILES[$league->slug]['about'] ?? null;
    }

    /**
     * The words a story must contain to count as news about a competition. Competitions with a generic name, such as
     * "Test Series", are left out: a match on those words would pull in unrelated stories.
     *
     * @return array<int, string>
     */
    public static function searchTerms(League $league): array
    {
        if (in_array($league->slug, self::GENERIC, true)) {
            return [];
        }

        return [$league->name, ...(self::ALIASES[$league->slug] ?? [])];
    }

    /** @var array<int, string> */
    private const GENERIC = [
        'one-day-international',
        'one-day-international-women',
        'twenty20-international',
        'twenty20-international-women',
        'test-series',
        'test-series-women',
        'one-day-cup',
    ];

    /** @var array<string, array<int, string>> */
    private const ALIASES = [
        'big-bash-league' => ['Big Bash', 'BBL'],
        'womens-big-bash-league' => ['WBBL'],
        'womens-premier-league' => ['WPL'],
        'ashes-series' => ['Ashes'],
        'syed-mushtaq-ali-trophy' => ['Syed Mushtaq Ali'],
        'icc-world-test-championship' => ['World Test Championship', 'WTC'],
        'international-league-t20' => ['ILT20'],
        'county-championship-division-one' => ['County Championship'],
        'county-championship-division-two' => ['County Championship'],
        'indian-premier-league' => ['IPL'],
        'pakistan-super-league' => ['PSL'],
        'bangladesh-premier-league' => ['BPL'],
    ];

    /**
     * @var array<string, array{group?: string, about: string}>
     */
    private const PROFILES = [
        'one-day-international' => [
            'group' => self::INTERNATIONAL,
            'about' => 'One Day Internationals are 50-over matches between the national men\'s teams of ICC member countries. Each side bats once, for a maximum of 50 overs. This page follows the ODI series and matches on the TMN Sport schedule.',
        ],
        'twenty20-international' => [
            'group' => self::INTERNATIONAL,
            'about' => 'Twenty20 Internationals are 20-over matches between the national men\'s teams of ICC member countries. This page follows the T20I series and matches on the TMN Sport schedule.',
        ],
        'test-series' => [
            'group' => self::INTERNATIONAL,
            'about' => 'Test matches are the longest format of the game: up to five days, two innings for each side. This page follows the men\'s Test series and one-off Tests on the TMN Sport schedule.',
        ],
        'one-day-international-women' => [
            'group' => self::WOMEN,
            'about' => 'Women\'s One Day Internationals are 50-over matches between the national women\'s teams of ICC member countries. This page follows the women\'s ODI series on the TMN Sport schedule.',
        ],
        'twenty20-international-women' => [
            'group' => self::WOMEN,
            'about' => 'Women\'s Twenty20 Internationals are 20-over matches between the national women\'s teams of ICC member countries. This page follows the women\'s T20I series on the TMN Sport schedule.',
        ],
        'test-series-women' => [
            'group' => self::WOMEN,
            'about' => 'Women\'s Tests are played over up to four days, with two innings for each side. They are rare, so each one is an event. This page follows the women\'s Test matches on the TMN Sport schedule.',
        ],
        'ashes-series' => [
            'group' => self::INTERNATIONAL,
            'about' => 'The Ashes is the oldest rivalry in Test cricket, between England and Australia. It began in 1882, when Australia beat England at The Oval and a mock obituary for English cricket said its "ashes" would be taken to Australia. The two countries play for a small urn, usually over five Tests, and the series alternates between England and Australia.',
        ],
        'womens-ashes' => [
            'group' => self::WOMEN,
            'about' => 'The Women\'s Ashes is the contest between the England and Australia women\'s teams. Since 2013-14 it has been decided on points across Test, one-day and Twenty20 international matches, so a side can win the Ashes without winning the Test.',
        ],
        'icc-mens-cricket-world-cup' => [
            'group' => self::ICC,
            'about' => 'The ICC Men\'s Cricket World Cup is the main 50-over tournament in the game. The first one was played in England in 1975, and it is held every four years. Australia have won it more often than any other side, with six titles.',
        ],
        'icc-cricket-world-cup-qualifier-play-off' => [
            'group' => self::ICC,
            'about' => 'The ICC Cricket World Cup Qualifier Play-off is part of the road to the ICC Men\'s Cricket World Cup. It belongs to the ICC\'s qualification pathway, where the results decide which sides move on towards the tournament.',
        ],
        'icc-world-test-championship' => [
            'group' => self::ICC,
            'about' => 'The ICC World Test Championship ranks the leading Test nations over a two-year cycle, with points for each match in a series, and the top two sides meet in a final. The first final was played at Southampton in 2021, when New Zealand beat India. Australia won the second, at The Oval in 2023, and South Africa won the third, at Lord\'s in 2025.',
        ],
        'icc-u19-womens-t20-world-cup' => [
            'group' => self::ICC,
            'about' => 'The ICC Under-19 Women\'s T20 World Cup is the global tournament for the next generation of women\'s players, and a first step for many future internationals. The first edition was played in South Africa in 2023.',
        ],
        'icc-womens-emerging-nations-trophy' => [
            'group' => self::ICC,
            'about' => 'The ICC Women\'s Emerging Nations Trophy is an International Cricket Council competition for developing women\'s sides.',
        ],
        'icc-mens-t20-world-cup' => [
            'group' => self::ICC,
            'about' => 'The ICC Men\'s T20 World Cup is the global tournament of the shortest format. The first one was played in South Africa in 2007, and India won it.',
        ],
        'asia-cup-rising-stars' => [
            'group' => self::DOMESTIC,
            'about' => 'The Asia Cup Rising Stars is a limited-overs tournament for emerging players from Asian sides, organised by the Asian Cricket Council. It began as the ACC Emerging Teams Asia Cup in 2013 and is played mostly by A teams and development squads.',
        ],
        'big-bash-league' => [
            'group' => self::FRANCHISE,
            'about' => 'The Big Bash League is Australia\'s Twenty20 franchise competition, run by Cricket Australia. It started in the 2011-12 season with eight city-based teams and is played over the Australian summer, around the Christmas and New Year holidays.',
        ],
        'womens-big-bash-league' => [
            'group' => self::WOMEN,
            'about' => 'The Women\'s Big Bash League is the women\'s Twenty20 franchise competition run by Cricket Australia, played alongside the men\'s Big Bash League. It began in the 2015-16 season and brings together leading Australian and overseas players.',
        ],
        'sa20' => [
            'group' => self::FRANCHISE,
            'about' => 'SA20 is South Africa\'s Twenty20 franchise league, run by Cricket South Africa. It was first played in January 2023 with six teams, each linked to a South African city.',
        ],
        'international-league-t20' => [
            'group' => self::FRANCHISE,
            'about' => 'The International League T20, or ILT20, is the United Arab Emirates\' Twenty20 franchise league, run by the Emirates Cricket Board. It was first played in January 2023 with six teams.',
        ],
        'afghanistan-premier-league' => [
            'group' => self::FRANCHISE,
            'about' => 'The Afghanistan Premier League is the Twenty20 franchise competition of the Afghanistan Cricket Board, launched in 2018. It features teams from Afghan regions and many of the country\'s international players.',
        ],
        'indian-premier-league' => [
            'group' => self::FRANCHISE,
            'about' => 'The Indian Premier League is the Twenty20 franchise competition of the Board of Control for Cricket in India. It began in 2008 and is one of the most watched and best paid leagues in cricket.',
        ],
        'pakistan-super-league' => [
            'group' => self::FRANCHISE,
            'about' => 'The Pakistan Super League is the Twenty20 franchise competition of the Pakistan Cricket Board, first played in 2016.',
        ],
        'bangladesh-premier-league' => [
            'group' => self::FRANCHISE,
            'about' => 'The Bangladesh Premier League is the Twenty20 franchise competition of the Bangladesh Cricket Board, first played in 2012.',
        ],
        'womens-premier-league' => [
            'group' => self::WOMEN,
            'about' => 'The Women\'s Premier League is India\'s women\'s Twenty20 franchise competition, run by the Board of Control for Cricket in India. The first season was played in 2023 with five teams.',
        ],
        'sheffield-shield' => [
            'group' => self::DOMESTIC,
            'about' => 'The Sheffield Shield is Australia\'s first-class competition, played between the state teams over four days. It has been contested since the 1892-93 season, and it is the main path to the Australian Test team.',
        ],
        'ranji-trophy' => [
            'group' => self::DOMESTIC,
            'about' => 'The Ranji Trophy is India\'s first-class championship, played over four days between state and regional teams. It has been contested since 1934-35 and is named after the cricketer Ranjitsinhji. It is the main route into the Indian Test team.',
        ],
        'syed-mushtaq-ali-trophy' => [
            'group' => self::DOMESTIC,
            'about' => 'The Syed Mushtaq Ali Trophy is India\'s domestic Twenty20 championship, run by the BCCI between state and regional teams. It has been played since the 2009-10 season and is named after the batter Syed Mushtaq Ali. It is a main place for players to be noticed before the IPL.',
        ],
        'vijay-hazare-trophy' => [
            'group' => self::DOMESTIC,
            'about' => 'The Vijay Hazare Trophy is India\'s domestic 50-over championship, played between state and regional teams and named after the batter Vijay Hazare. It is the Indian counterpart of the one-day cups played in other countries.',
        ],
        'quaid-e-azam-trophy' => [
            'group' => self::DOMESTIC,
            'about' => 'The Quaid-e-Azam Trophy is Pakistan\'s first-class championship, run by the Pakistan Cricket Board. It has been played since 1953-54 and is a main route into the Pakistan Test team.',
        ],
        'national-t20-cup' => [
            'group' => self::DOMESTIC,
            'about' => 'The National T20 Cup is Pakistan\'s domestic Twenty20 championship, run by the Pakistan Cricket Board between regional teams. It is a main place for young players to earn a call-up to the national side or a franchise.',
        ],
        'plunket-shield' => [
            'group' => self::DOMESTIC,
            'about' => 'The Plunket Shield is New Zealand\'s first-class competition, played over four days between the major associations. It has been contested since 1906-07 and is named after Lord Plunket, a former Governor of New Zealand.',
        ],
        'the-ford-trophy' => [
            'group' => self::DOMESTIC,
            'about' => 'The Ford Trophy is New Zealand\'s domestic 50-over competition, played between the six major associations during the New Zealand summer.',
        ],
        'super-smash' => [
            'group' => self::DOMESTIC,
            'about' => 'The Super Smash is New Zealand\'s domestic Twenty20 competition, run by New Zealand Cricket between six major associations.',
        ],
        'womens-super-smash' => [
            'group' => self::WOMEN,
            'about' => 'The Women\'s Super Smash is New Zealand\'s women\'s domestic Twenty20 competition, played between the six major associations, alongside the men\'s Super Smash.',
        ],
        'one-day-cup' => [
            'group' => self::DOMESTIC,
            'about' => 'The One-Day Cup is Australia\'s domestic 50-over competition, played between the state teams during the Australian summer.',
        ],
        'county-championship-division-one' => [
            'group' => self::DOMESTIC,
            'about' => 'The County Championship is the first-class competition of England and Wales, played over four days between the first-class counties. It has been recognised since 1890. Division One holds the top counties, who play for the title; the bottom sides are relegated at the end of the season.',
        ],
        'county-championship-division-two' => [
            'group' => self::DOMESTIC,
            'about' => 'Division Two of the County Championship holds the first-class counties of England and Wales outside the top flight. The best finishers are promoted to Division One at the end of the season.',
        ],
        'royal-london-one-day-cup' => [
            'group' => self::DOMESTIC,
            'about' => 'The One-Day Cup is the domestic 50-over competition of England and Wales, played between the first-class counties.',
        ],
        't20-blast' => [
            'group' => self::DOMESTIC,
            'about' => 'The T20 Blast is the domestic Twenty20 competition of England and Wales, played between the first-class counties. It was first held in 2003, and its matches are played mostly on summer evenings.',
        ],
        't20-blast-womens' => [
            'group' => self::WOMEN,
            'about' => 'The women\'s T20 Blast is the domestic Twenty20 competition for the women\'s sides of the English counties, played in the early summer.',
        ],
        'logan-cup' => [
            'group' => self::DOMESTIC,
            'about' => 'The Logan Cup is Zimbabwe\'s first-class competition, played over four days between the country\'s provincial franchises.',
        ],
        'pro50-championship' => [
            'group' => self::DOMESTIC,
            'about' => 'The Pro50 Championship is Zimbabwe\'s domestic 50-over competition, played between the country\'s provincial franchises, including the Mashonaland Eagles, Matabeleland Tuskers, Mid West Rhinos and Southern Rocks.',
        ],
    ];
}
