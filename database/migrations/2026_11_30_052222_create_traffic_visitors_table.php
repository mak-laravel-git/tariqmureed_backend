<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('traffic_visitors', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            // A one-day scrambled code, never the IP address (see TrafficVisitor).
            $table->char('visitor', 64);
            $table->string('device', 10);
            $table->string('browser', 30);
            $table->string('source', 100);
            $table->unsignedInteger('views')->default(0);
            $table->timestamp('last_seen_at')->index();
            $table->unique(['day', 'visitor']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('traffic_visitors');
    }
};
