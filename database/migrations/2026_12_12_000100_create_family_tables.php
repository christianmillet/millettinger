<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The relationships pillar: households, people (with or without a login),
     * the family links between them, and the tribes people belong to.
     */
    public function up(): void
    {
        Schema::create('households', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('postal_code')->nullable();
            $table->timestamps();
        });

        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('nickname')->nullable();
            $table->string('maiden_name')->nullable();
            $table->date('birth_date')->nullable();
            $table->date('death_date')->nullable();
            $table->boolean('deceased')->default(false);
            $table->string('email')->nullable()->index();
            $table->string('phone')->nullable();
            $table->foreignId('household_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('person_id')->nullable()->after('id')->unique()->constrained()->nullOnDelete();
            $table->string('role')->default('member')->after('email');
        });

        Schema::create('relationships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('relative_id')->constrained('people')->cascadeOnDelete();
            $table->string('relation');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->unique(['person_id', 'relative_id', 'relation']);
        });

        // Tribes: the family's own word for its circles. The Millet tribe, the
        // Ettinger tribe, and inside those Ettinger Illinois or Jeff Millet's.
        // Not strictly bloodlines, so friends belong too. A tribe may sit
        // inside a bigger one (parent_id) and be related to others without
        // being inside them (tribe_links, stored both ways).
        Schema::create('tribes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('tribes')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('cover_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('person_tribe', function (Blueprint $table) {
            $table->foreignId('tribe_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->boolean('is_steward')->default(false);
            $table->primary(['tribe_id', 'person_id']);
        });

        Schema::create('tribe_links', function (Blueprint $table) {
            $table->foreignId('tribe_id')->constrained()->cascadeOnDelete();
            $table->foreignId('related_id')->constrained('tribes')->cascadeOnDelete();
            $table->string('note')->nullable();
            $table->primary(['tribe_id', 'related_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tribe_links');
        Schema::dropIfExists('person_tribe');
        Schema::dropIfExists('tribes');
        Schema::dropIfExists('relationships');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('person_id');
            $table->dropColumn('role');
        });
        Schema::dropIfExists('people');
        Schema::dropIfExists('households');
    }
};
