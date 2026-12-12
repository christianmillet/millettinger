<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Photos (an event's album, or a family photo on someone's page), the
     * people tagged in them, comments on events and photos, and the bits of
     * a person's page that TrojanConnect's member page carries.
     */
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->text('bio')->nullable()->after('phone');
            $table->string('avatar_path')->nullable()->after('bio');
        });

        Schema::create('photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind')->default('photo');
            $table->string('mime')->nullable();
            $table->string('disk');
            $table->string('path');
            $table->string('thumb_path')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('caption', 500)->nullable();
            $table->date('taken_on')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'created_at']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->string('stream_url')->nullable()->after('address');
            $table->boolean('is_virtual')->default(false)->after('stream_url');
        });

        Schema::table('rsvps', function (Blueprint $table) {
            $table->timestamp('invited_at')->nullable()->after('note');
        });

        Schema::create('person_photo', function (Blueprint $table) {
            $table->foreignId('photo_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('tagged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->primary(['photo_id', 'person_id']);
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->morphs('commentable');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
        Schema::dropIfExists('person_photo');
        Schema::dropIfExists('photos');
        Schema::table('rsvps', fn (Blueprint $table) => $table->dropColumn('invited_at'));
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn(['stream_url', 'is_virtual']));
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn(['bio', 'avatar_path']);
        });
    }
};
