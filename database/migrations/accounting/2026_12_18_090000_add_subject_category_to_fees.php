<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hands-on (laboratory) fees tied to a subject category, as in the old system ("Handson sub catg"):
 * charged for each carried subject of that category (e.g. "Capstone Project" covers ITPC 019, ITPC 020, ...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fees', function (Blueprint $table) {
            $table->string('subject_category', 100)->nullable()->after('subject_id');
        });
    }

    public function down(): void
    {
        Schema::table('fees', function (Blueprint $table) {
            $table->dropColumn('subject_category');
        });
    }
};
