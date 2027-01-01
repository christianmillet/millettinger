<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sorting a pile of photos before it reaches the album: the batch someone
     * uploaded, what was made of each photo, which ones lead their moment,
     * and who the event is for.
     */
    public function up(): void
    {
        Schema::create('photo_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // "upload" sorts new photos; "album" picks highlights from an album that is already up.
            $table->string('kind')->default('upload');
            $table->string('status')->default('open');
            $table->json('moments')->nullable();
            // Some photos were sorted without Claude (not connected, or a call failed).
            $table->boolean('by_hand')->default(false);
            $table->timestamps();

            $table->index(['event_id', 'user_id', 'status']);
        });

        Schema::table('photos', function (Blueprint $table) {
            $table->foreignId('batch_id')->nullable()->after('chapter_id')->constrained('photo_batches')->nullOnDelete();
            $table->dateTime('taken_at')->nullable()->after('taken_on');
            $table->boolean('highlight')->default(false)->after('taken_at');
            $table->unsignedTinyInteger('score')->nullable()->after('highlight');
            $table->float('sharpness')->nullable()->after('score');
            $table->string('fingerprint', 64)->nullable()->after('sharpness');
            $table->json('look')->nullable()->after('fingerprint');
        });

        Schema::create('event_honorees', function (Blueprint $table) {
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->primary(['event_id', 'person_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_honorees');
        Schema::table('photos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('batch_id');
            $table->dropColumn(['taken_at', 'highlight', 'score', 'sharpness', 'fingerprint', 'look']);
        });
        Schema::dropIfExists('photo_batches');
    }
};
