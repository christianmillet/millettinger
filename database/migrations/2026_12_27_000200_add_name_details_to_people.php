<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Telling apart relatives who share a name, and the year someone died when that is all anyone knows. */
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->string('middle_name', 80)->nullable()->after('first_name');
            $table->string('name_note', 40)->nullable()->after('nickname');
            $table->unsignedSmallInteger('death_year')->nullable()->after('death_date');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn(['middle_name', 'name_note', 'death_year']);
        });
    }
};
