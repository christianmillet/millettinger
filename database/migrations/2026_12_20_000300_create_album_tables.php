<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The event album: chapters that tell the day in parts, a cover the host
     * picks from the album, hearts everyone can see, replies one level deep,
     * and a photo hidden by someone in it.
     */
    public function up(): void
    {
        Schema::create('chapters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('story')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['event_id', 'position']);
        });

        Schema::table('photos', function (Blueprint $table) {
            $table->foreignId('chapter_id')->nullable()->after('moment_id')->constrained()->nullOnDelete();
            // Hidden by someone in the photo (or an adult in a child's
            // household). Only the one who hid it can show it again.
            $table->timestamp('hidden_at')->nullable()->after('reviewed_at');
            $table->foreignId('hidden_by')->nullable()->after('hidden_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('cover_photo_id')->nullable()->after('cover_path')->constrained('photos')->nullOnDelete();
        });

        Schema::create('hearts', function (Blueprint $table) {
            $table->foreignId('photo_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['photo_id', 'user_id']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('user_id')->constrained('comments')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('comments', fn (Blueprint $table) => $table->dropConstrainedForeignId('parent_id'));
        Schema::dropIfExists('hearts');
        Schema::table('events', fn (Blueprint $table) => $table->dropConstrainedForeignId('cover_photo_id'));
        Schema::table('photos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('hidden_by');
            $table->dropColumn('hidden_at');
            $table->dropConstrainedForeignId('chapter_id');
        });
        Schema::dropIfExists('chapters');
    }
};
