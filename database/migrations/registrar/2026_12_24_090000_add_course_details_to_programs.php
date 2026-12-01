<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Course details from the old system's course listing: longer codes (e.g. "BSBA-EP Non-ABM BSBA-HRM (NON-ABM)
 * EVENING"), major, classification (Baccalaureate, Diploma, Vocational, CPCD...), college offering (College,
 * Senior High School, TVET, Lithan) and class (Regular / Evening).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->string('code', 60)->change();
            $table->string('major', 150)->nullable()->after('name');
            $table->string('classification', 50)->nullable()->after('major');
            $table->string('offering', 50)->nullable()->after('classification');
            $table->string('class_schedule', 20)->nullable()->after('offering');
        });
    }

    public function down(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->dropColumn(['major', 'classification', 'offering', 'class_schedule']);
        });
    }
};
