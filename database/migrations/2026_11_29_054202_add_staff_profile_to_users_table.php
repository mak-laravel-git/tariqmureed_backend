<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('email');
            $table->text('bio')->nullable()->after('avatar');
            $table->string('employee_id', 30)->nullable()->unique()->after('bio');
            // The unguessable part of the address of the public profile that a staff member's QR code opens.
            $table->string('public_token', 64)->nullable()->unique()->after('employee_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['employee_id']);
            $table->dropUnique(['public_token']);
            $table->dropColumn(['phone', 'bio', 'employee_id', 'public_token']);
        });
    }
};
