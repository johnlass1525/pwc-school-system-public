<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * From the old system's subject listing: subject category (Lecture, Lec./Lab., or the hands-on category
 * that laboratory fees are tied to, e.g. "PE 1") and the minimum / maximum students per class.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->string('category', 100)->nullable()->after('subject_group');
            $table->unsignedSmallInteger('min_students')->nullable()->after('category');
            $table->unsignedSmallInteger('max_students')->nullable()->after('min_students');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropColumn(['category', 'min_students', 'max_students']);
        });
    }
};
