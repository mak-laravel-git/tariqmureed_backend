<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('videos', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('slug')->unique();
            $table->string('category', 60)->default('Highlights');
            $table->text('description')->nullable();
            // A file uploaded to the media library, or the link of a video site (YouTube, Vimeo, Facebook ...).
            $table->string('source', 10)->default('file');
            $table->string('url', 2000);
            $table->string('thumbnail', 2000)->nullable();
            $table->string('duration', 12)->nullable();
            $table->string('status', 20)->default('Draft');
            $table->boolean('is_featured')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->unsignedBigInteger('views')->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('videos');
    }
};
