<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->boolean('show_in_footer')->default(false)->after('status');
        });

        // The footer has always listed the categories the website has, so every active one stays there until an
        // administrator takes it out.
        DB::table('categories')->where('status', 'Active')->update(['show_in_footer' => true]);
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('show_in_footer');
        });
    }
};
