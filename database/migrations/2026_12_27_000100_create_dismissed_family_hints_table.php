<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Suggested family links someone said aren't right, kept both ways like the links themselves. */
    public function up(): void
    {
        Schema::create('dismissed_family_hints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('relative_id')->constrained('people')->cascadeOnDelete();
            $table->string('relation');
            $table->foreignId('dismissed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['person_id', 'relative_id', 'relation']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dismissed_family_hints');
    }
};
