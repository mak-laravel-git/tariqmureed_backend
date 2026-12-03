<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The main home ground of national sides that have one. The data feed carries no home ground for a team, and
     * the grounds of a team's few home matches on record say little about it, so these are stored on the team.
     *
     * @var array<string, string>
     */
    private const GROUNDS = [
        'india' => 'Narendra Modi Stadium, Ahmedabad',
        'new-zealand' => 'Eden Park, Auckland',
        'south-africa' => 'The Wanderers Stadium, Johannesburg',
        'pakistan' => 'Gaddafi Stadium, Lahore',
        'australia' => 'Melbourne Cricket Ground, Melbourne',
        'england' => "Lord's, London",
        'sri-lanka' => 'R. Premadasa Stadium, Colombo',
        'bangladesh' => 'Shere Bangla National Stadium, Mirpur',
        'zimbabwe' => 'Harare Sports Club, Harare',
        'scotland' => 'The Grange, Edinburgh',
        'ireland' => 'Malahide Cricket Club Ground, Dublin',
        'netherlands' => 'VRA Cricket Ground, Amstelveen',
    ];

    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->string('home_ground')->nullable()->after('national_team');
        });

        foreach (self::GROUNDS as $slug => $ground) {
            DB::table('teams')->where('slug', $slug)->where('national_team', true)->update(['home_ground' => $ground]);
        }
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn('home_ground');
        });
    }
};
