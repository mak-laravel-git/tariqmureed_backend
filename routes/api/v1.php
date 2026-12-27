<?php

use App\Http\Controllers\Api\V1\AdController;
use App\Http\Controllers\Api\V1\AdEventController;
use App\Http\Controllers\Api\V1\Admin\ActivityLogController as AdminActivityLogController;
use App\Http\Controllers\Api\V1\Admin\AdvertisementController as AdminAdvertisementController;
use App\Http\Controllers\Api\V1\Admin\AnalyticsController as AdminAnalyticsController;
use App\Http\Controllers\Api\V1\Admin\ArticleController as AdminArticleController;
use App\Http\Controllers\Api\V1\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Api\V1\Admin\CompetitionController as AdminCompetitionController;
use App\Http\Controllers\Api\V1\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\V1\Admin\GoogleAdsController as AdminGoogleAdsController;
use App\Http\Controllers\Api\V1\Admin\GoogleAnalyticsController as AdminGoogleAnalyticsController;
use App\Http\Controllers\Api\V1\Admin\HomeTeamController as AdminHomeTeamController;
use App\Http\Controllers\Api\V1\Admin\LiveCentreController as AdminLiveCentreController;
use App\Http\Controllers\Api\V1\Admin\MailSettingsController as AdminMailSettingsController;
use App\Http\Controllers\Api\V1\Admin\MediaController as AdminMediaController;
use App\Http\Controllers\Api\V1\Admin\NewsletterSubscriberController as AdminNewsletterSubscriberController;
use App\Http\Controllers\Api\V1\Admin\PageController as AdminPageController;
use App\Http\Controllers\Api\V1\Admin\ProfileController as AdminProfileController;
use App\Http\Controllers\Api\V1\Admin\RoleController as AdminRoleController;
use App\Http\Controllers\Api\V1\Admin\SeoController as AdminSeoController;
use App\Http\Controllers\Api\V1\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Api\V1\Admin\SportMonksIntegrationController;
use App\Http\Controllers\Api\V1\Admin\StaffController as AdminStaffController;
use App\Http\Controllers\Api\V1\Admin\VideoController as AdminVideoController;
use App\Http\Controllers\Api\V1\Admin\WriterController as AdminWriterController;
use App\Http\Controllers\Api\V1\ArticleController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CompetitionController;
use App\Http\Controllers\Api\V1\MatchController;
use App\Http\Controllers\Api\V1\MatchdayController;
use App\Http\Controllers\Api\V1\NewsController;
use App\Http\Controllers\Api\V1\NewsletterController;
use App\Http\Controllers\Api\V1\PageController;
use App\Http\Controllers\Api\V1\PageExistsController;
use App\Http\Controllers\Api\V1\PlayerController;
use App\Http\Controllers\Api\V1\RankingController;
use App\Http\Controllers\Api\V1\SeoController;
use App\Http\Controllers\Api\V1\SeriesController;
use App\Http\Controllers\Api\V1\SiteSettingsController;
use App\Http\Controllers\Api\V1\StaffProfileController;
use App\Http\Controllers\Api\V1\StatsController;
use App\Http\Controllers\Api\V1\TeamController;
use App\Http\Controllers\Api\V1\TickerController;
use App\Http\Controllers\Api\V1\VideoController;
use App\Http\Controllers\Api\V1\VisitController;
use App\Http\Controllers\Api\V1\WriterController;
use App\Http\Middleware\UseVisitorTimezone;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 Routes
|--------------------------------------------------------------------------
|
| Controllers live in app/Http/Controllers/Api/V1/{Domain}.
| Form requests: app/Http/Requests/Api/V1/{Domain}.
| API resources: app/Http/Resources/Api/V1.
|
| Authentication uses Sanctum personal access tokens:
| send "Authorization: Bearer <token>" on protected routes.
|
*/

// ── Authentication ───────────────────────────────────────────────────────────
Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function () {
    Route::post('login', 'login')->middleware('throttle:auth')->name('login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', 'me')->name('me');
        Route::post('logout', 'logout')->name('logout');
    });
});

// ── Cricket data (public, read-only, served from the local database) ─────────
// The data is copied from SportMonks by `php artisan sportmonks:sync`, never fetched per request.
Route::get('competitions', [CompetitionController::class, 'index'])->name('competitions.index');
Route::get('competitions/spotlight', [CompetitionController::class, 'spotlight'])->name('competitions.spotlight');

Route::get('matches', [MatchController::class, 'index'])->middleware(UseVisitorTimezone::class)->name('matches.index');
Route::get('matches/summary', [MatchController::class, 'summary'])->middleware(UseVisitorTimezone::class)->name('matches.summary');
Route::get('matches/{slug}', [MatchController::class, 'show'])->middleware(UseVisitorTimezone::class)->name('matches.show');
Route::get('matchday', MatchdayController::class)->middleware(UseVisitorTimezone::class)->name('matchday');

Route::get('series', [SeriesController::class, 'index'])->name('series.index');
Route::get('series/{slug}', [SeriesController::class, 'show'])->name('series.show');

Route::get('teams', [TeamController::class, 'index'])->name('teams.index');
Route::get('teams/directory', [TeamController::class, 'directory'])->name('teams.directory');
Route::get('teams/home', [TeamController::class, 'home'])->name('teams.home');
Route::get('teams/{slug}', [TeamController::class, 'show'])->name('teams.show');
Route::get('teams/{slug}/fixtures', [TeamController::class, 'fixtures'])->middleware(UseVisitorTimezone::class)->name('teams.fixtures');
Route::get('teams/{slug}/schedule', [TeamController::class, 'schedule'])->middleware(UseVisitorTimezone::class)->name('teams.schedule');

Route::get('players', [PlayerController::class, 'index'])->name('players.index');
Route::get('players/trending', [PlayerController::class, 'trending'])->name('players.trending');
Route::get('players/{slug}', [PlayerController::class, 'show'])->name('players.show');

// ── Admin: SportMonks integration ────────────────────────────────────────────
Route::prefix('integrations/sportmonks')->name('integrations.sportmonks.')
    ->middleware('auth:sanctum')
    ->controller(SportMonksIntegrationController::class)
    ->group(function () {
        Route::get('/', 'show')->middleware('can:integrations.view')->name('show');
        Route::post('sync', 'sync')->middleware('can:integrations.sync')->name('sync');
    });

// ── Public site content (edited in the admin dashboard) ──────────────────────
// ── Stories and authors (written in the admin dashboard) ─────────────────────
Route::get('articles/featured', [ArticleController::class, 'featured'])->name('articles.featured');
Route::get('articles/top-headlines', [ArticleController::class, 'topHeadlines'])->name('articles.top-headlines');
Route::get('articles/most-read', [ArticleController::class, 'mostRead'])->name('articles.most-read');
Route::get('articles', [ArticleController::class, 'index'])->name('articles.index');
Route::get('articles/{slug}', [ArticleController::class, 'show'])->name('articles.show');
Route::get('articles/{slug}/exists', [ArticleController::class, 'exists'])->name('articles.exists');
Route::get('exists/{type}/{slug}', PageExistsController::class)->whereIn('type', ['matches', 'players', 'teams', 'series', 'writers', 'videos'])->name('pages.exists');
Route::get('news', NewsController::class)->name('news');
Route::get('categories/footer', [CategoryController::class, 'footer'])->name('categories.footer');
Route::get('rankings', RankingController::class)->name('rankings');
Route::get('stats', [StatsController::class, 'stats'])->name('stats');
Route::get('stats/highlights', [StatsController::class, 'highlights'])->name('stats.highlights');
Route::get('stats/batting-leaders', [StatsController::class, 'battingLeaders'])->name('stats.batting-leaders');
Route::get('records', [StatsController::class, 'records'])->name('records');
Route::get('videos', [VideoController::class, 'index'])->name('videos.index');
Route::get('videos/highlights', [VideoController::class, 'highlights'])->name('videos.highlights');
Route::get('videos/{slug}', [VideoController::class, 'show'])->name('videos.show');
Route::get('writers', [WriterController::class, 'index'])->name('writers.index');
Route::get('writers/{slug}', [WriterController::class, 'show'])->name('writers.show');
Route::get('writers/{slug}/articles', [WriterController::class, 'articles'])->name('writers.articles');

Route::get('ads', AdController::class)->name('ads');
// Views and clicks arrive through the website's server, so they have their own limit and do not use up the
// general one that the website's page requests share.
Route::post('ads/{id}/events', AdEventController::class)
    ->whereNumber('id')
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:ad-events')
    ->name('ads.events');
Route::post('visits', VisitController::class)
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:visits')
    ->name('visits');
Route::get('ticker', TickerController::class)->middleware(UseVisitorTimezone::class)->name('ticker');
Route::post('newsletter/subscribers', NewsletterController::class)->name('newsletter.subscribe');

Route::get('settings', SiteSettingsController::class)->name('settings.show');
Route::get('seo', [SeoController::class, 'show'])->name('seo.show');
Route::get('sitemap', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('pages/{slug}', [PageController::class, 'show'])->name('pages.show');
Route::get('staff-profiles/{token}', StaffProfileController::class)->middleware('throttle:300,1')->name('staff-profiles.show');

// ── Admin dashboard API (the Next.js admin calls /api/v1/admin/...) ──────────
Route::prefix('admin')->name('admin.')->middleware('auth:sanctum')->group(function () {
    Route::get('dashboard', AdminDashboardController::class)->middleware('can:dashboard.view')->name('dashboard');
    Route::get('analytics', AdminAnalyticsController::class)->middleware('can:dashboard.view')->name('analytics');

    // The signed-in administrator's own account: no permission needed.
    Route::put('profile', [AdminProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [AdminProfileController::class, 'password'])->middleware('throttle:auth')->name('profile.password');

    Route::prefix('staff')->name('staff.')->controller(AdminStaffController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:users.index')->name('index');
        Route::post('/', 'store')->middleware('can:users.create')->name('store');
        Route::get('roles', 'roles')->middleware('can:users.index')->name('roles');
        Route::get('employee-id', 'employeeId')->middleware('can:users.view')->name('employee-id');
        Route::put('employee-id-prefix', 'prefix')->middleware('can:users.edit')->name('employee-id-prefix');
        Route::post('{id}/qr', 'qr')->middleware('can:users.view')->name('qr');
        Route::get('{id}', 'show')->middleware('can:users.view')->name('show');
        Route::put('{id}', 'update')->middleware('can:users.edit')->name('update');
        Route::delete('{id}', 'destroy')->middleware('can:users.delete')->name('destroy');
    });

    Route::get('roles/permissions', [AdminRoleController::class, 'permissions'])->middleware('can:roles.view')->name('roles.permissions');
    Route::put('roles/{role}/permissions', [AdminRoleController::class, 'update'])->middleware('can:roles.edit')->name('roles.update');
    Route::post('roles', [AdminRoleController::class, 'store'])->middleware('can:roles.create')->name('roles.store');
    Route::delete('roles/{role}', [AdminRoleController::class, 'destroy'])->middleware('can:roles.delete')->name('roles.destroy');

    Route::get('articles/tags', [AdminArticleController::class, 'tags'])->middleware('can:articles.index')->name('articles.tags');
    // Needs the permission to write or to edit stories (checked by the controller).
    Route::post('articles/preview', [AdminArticleController::class, 'preview'])->name('articles.preview');
    Route::post('articles/video-link', [AdminArticleController::class, 'videoLink'])->middleware('throttle:30,1')->name('articles.video-link');
    Route::get('advertisements/placements', [AdminAdvertisementController::class, 'placements'])->middleware('can:advertisements.index')->name('advertisements.placements');
    Route::get('advertisements/report', [AdminAdvertisementController::class, 'report'])->middleware('can:advertisements.index')->name('advertisements.report');

    Route::prefix('google-ads')->name('google-ads.')->controller(AdminGoogleAdsController::class)->group(function () {
        Route::get('/', 'show')->middleware('can:advertisements.index')->name('show');
        // The AdSense connection is a website setting: only those who may change settings can set it up.
        Route::put('credentials', 'credentials')->middleware('can:settings.edit')->name('credentials');
        Route::post('authorization', 'authorization')->middleware('can:settings.edit')->name('authorization');
        Route::post('connect', 'connect')->middleware('can:settings.edit')->name('connect');
        Route::delete('connection', 'disconnect')->middleware('can:settings.edit')->name('disconnect');
    });

    Route::prefix('google-analytics')->name('google-analytics.')->controller(AdminGoogleAnalyticsController::class)->group(function () {
        Route::get('/', 'show')->middleware('can:dashboard.view')->name('show');
        // The Analytics connection is a website setting too.
        Route::put('credentials', 'credentials')->middleware('can:settings.edit')->name('credentials');
        Route::post('authorization', 'authorization')->middleware('can:settings.edit')->name('authorization');
        Route::post('connect', 'connect')->middleware('can:settings.edit')->name('connect');
        Route::delete('connection', 'disconnect')->middleware('can:settings.edit')->name('disconnect');
    });

    // Modules that share the common admin table and form: path => [controller, permission prefix].
    foreach (
        [
            'articles' => [AdminArticleController::class, 'articles'],
            'categories' => [AdminCategoryController::class, 'categories'],
            'writers' => [AdminWriterController::class, 'writers'],
            'advertisements' => [AdminAdvertisementController::class, 'advertisements'],
        ] as $path => [$controller, $permission]
    ) {
        Route::prefix($path)->name("{$path}.")->controller($controller)->group(function () use ($permission) {
            Route::get('/', 'index')->middleware("can:{$permission}.index")->name('index');
            Route::post('/', 'store')->middleware("can:{$permission}.create")->name('store');
            Route::get('{id}', 'show')->middleware("can:{$permission}.view")->name('show');
            Route::put('{id}', 'update')->middleware("can:{$permission}.edit")->name('update');
            Route::delete('{id}', 'destroy')->middleware("can:{$permission}.delete")->name('destroy');
        });
    }

    // Videos are part of the media library, so its permissions apply: index lists and shows, create adds and edits.
    Route::prefix('videos')->name('videos.')->controller(AdminVideoController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:media.index')->name('index');
        Route::post('/', 'store')->middleware('can:media.create')->name('store');
        Route::get('{id}', 'show')->middleware('can:media.index')->name('show');
        Route::put('{id}', 'update')->middleware('can:media.create')->name('update');
        Route::delete('{id}', 'destroy')->middleware('can:media.delete')->name('destroy');
    });

    Route::get('media', [AdminMediaController::class, 'index'])->middleware('can:media.index')->name('media.index');
    Route::post('media', [AdminMediaController::class, 'store'])->middleware('can:media.create')->name('media.store');
    Route::delete('media/{id}', [AdminMediaController::class, 'destroy'])->middleware('can:media.delete')->name('media.destroy');
    Route::get('media/source', [AdminMediaController::class, 'source'])->middleware('can:media.index')->name('media.source');
    Route::post('media/{id}/crop', [AdminMediaController::class, 'crop'])->middleware('can:media.create')->name('media.crop');

    Route::get('activity-logs', [AdminActivityLogController::class, 'index'])->middleware('can:activity.index')->name('activity-logs.index');
    Route::get('activity-logs/{id}', [AdminActivityLogController::class, 'show'])->middleware('can:activity.index')->name('activity-logs.show');

    // The daily briefing's addresses are personal data, so they need the same permission as the website settings.
    Route::get('newsletter-subscribers', [AdminNewsletterSubscriberController::class, 'index'])->middleware('can:settings.view')->name('newsletter-subscribers.index');
    Route::get('newsletter-subscribers/{id}', [AdminNewsletterSubscriberController::class, 'show'])->middleware('can:settings.view')->name('newsletter-subscribers.show');

    // SMTP credentials live in the settings table; password never leaves the API.
    Route::get('mail', [AdminMailSettingsController::class, 'show'])->middleware('can:settings.view')->name('mail.show');
    Route::put('mail', [AdminMailSettingsController::class, 'update'])->middleware('can:settings.edit')->name('mail.update');
    Route::post('mail/test', [AdminMailSettingsController::class, 'test'])->middleware('can:settings.edit')->name('mail.test');

    Route::get('competitions', [AdminCompetitionController::class, 'index'])->middleware('can:integrations.view')->name('competitions.index');
    Route::get('competitions/arrangement', [AdminCompetitionController::class, 'arrangement'])->middleware('can:settings.view')->name('competitions.arrangement');
    Route::put('competitions/arrangement', [AdminCompetitionController::class, 'arrange'])->middleware('can:settings.edit')->name('competitions.arrange');
    Route::get('competitions/{id}', [AdminCompetitionController::class, 'show'])->middleware('can:integrations.view')->name('competitions.show');

    Route::get('home-teams', [AdminHomeTeamController::class, 'index'])->middleware('can:settings.view')->name('home-teams.index');
    Route::put('home-teams', [AdminHomeTeamController::class, 'update'])->middleware('can:settings.edit')->name('home-teams.update');

    Route::get('live-centre', [AdminLiveCentreController::class, 'index'])->middleware('can:settings.view')->name('live-centre.index');
    Route::put('live-centre', [AdminLiveCentreController::class, 'update'])->middleware('can:settings.edit')->name('live-centre.update');

    Route::prefix('integrations/sportmonks')->name('integrations.sportmonks.')
        ->controller(SportMonksIntegrationController::class)
        ->group(function () {
            Route::get('/', 'show')->middleware('can:integrations.view')->name('show');
            Route::post('sync', 'sync')->middleware('can:integrations.sync')->name('sync');
        });

    Route::get('settings', [AdminSettingsController::class, 'show'])->middleware('can:settings.view')->name('settings.show');
    Route::put('settings', [AdminSettingsController::class, 'update'])->middleware('can:settings.edit')->name('settings.update');

    Route::get('seo', [AdminSeoController::class, 'show'])->middleware('can:settings.view')->name('seo.show');
    Route::put('seo', [AdminSeoController::class, 'update'])->middleware('can:settings.edit')->name('seo.update');

    Route::prefix('pages')->name('pages.')->controller(AdminPageController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:pages.view')->name('index');
        Route::get('{slug}', 'show')->middleware('can:pages.view')->name('show');
        Route::put('{slug}', 'update')->middleware('can:pages.edit')->name('update');
        Route::delete('{slug}', 'destroy')->middleware('can:pages.edit')->name('destroy');
    });
});
