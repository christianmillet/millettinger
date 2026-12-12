<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The events pillar: events, the guest list as the host built it
     * (people, households, groups), and the resolved per-person RSVPs.
     */
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->boolean('all_day')->default(false);
            $table->string('location')->nullable();
            $table->string('address')->nullable();
            $table->string('cover_path')->nullable();
            $table->dateTime('rsvp_deadline')->nullable();
            $table->string('status')->default('draft');
            $table->foreignId('host_id')->constrained('users');
            $table->timestamps();

            $table->index(['status', 'starts_at']);
        });

        Schema::create('event_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->morphs('invitee');
            $table->timestamps();

            $table->unique(['event_id', 'invitee_type', 'invitee_id']);
        });

        Schema::create('rsvps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('status')->default('pending');
            $table->foreignId('responded_by')->nullable()->constrained('people')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'person_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rsvps');
        Schema::dropIfExists('event_invitations');
        Schema::dropIfExists('events');
    }
};
