<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Memories: the moment (something that happened, on a date, to certain
     * people, in a place, with photos and a few words), the places it
     * happens, the household pets that turn up in it, and the image filter's
     * verdict on every photo.
     */
    public function up(): void
    {
        Schema::create('places', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('name');
        });

        // Pets belong to a household and get a small page and story of their
        // own, but stay off the family tree.
        Schema::create('pets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('species')->nullable();
            $table->string('breed')->nullable();
            $table->date('born_on')->nullable();
            $table->date('joined_on')->nullable();
            $table->date('died_on')->nullable();
            $table->text('bio')->nullable();
            $table->string('avatar_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('moments', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('story')->nullable();
            $table->string('kind')->default('everyday');
            $table->date('happened_on');
            $table->string('date_precision')->default('day');
            $table->string('audience')->default('people');
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('place_id')->nullable()->constrained()->nullOnDelete();
            // A milestone belongs to a person, a household, a tribe or an event,
            // and only that owner may post it.
            $table->nullableMorphs('owner');
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['happened_on', 'id']);
        });

        Schema::create('moment_person', function (Blueprint $table) {
            $table->foreignId('moment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('role')->default('about');
            $table->primary(['moment_id', 'person_id']);
            $table->index('person_id');
        });

        Schema::create('moment_tribe', function (Blueprint $table) {
            $table->foreignId('moment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tribe_id')->constrained()->cascadeOnDelete();
            $table->primary(['moment_id', 'tribe_id']);
        });

        Schema::create('moment_pet', function (Blueprint $table) {
            $table->foreignId('moment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pet_id')->constrained()->cascadeOnDelete();
            $table->primary(['moment_id', 'pet_id']);
        });

        Schema::table('photos', function (Blueprint $table) {
            $table->foreignId('moment_id')->nullable()->after('event_id')->constrained()->nullOnDelete();
            // The image filter's verdict: clear, held (never shown), released
            // (a host overruled the filter).
            $table->string('screening')->default('clear')->after('taken_on');
            $table->string('screening_note')->nullable()->after('screening');
            $table->foreignId('reviewed_by')->nullable()->after('screening_note')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');

            $table->index('screening');
        });
    }

    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('moment_id');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropIndex(['screening']);
            $table->dropColumn(['screening', 'screening_note', 'reviewed_at']);
        });
        Schema::dropIfExists('moment_pet');
        Schema::dropIfExists('moment_tribe');
        Schema::dropIfExists('moment_person');
        Schema::dropIfExists('moments');
        Schema::dropIfExists('pets');
        Schema::dropIfExists('places');
    }
};
