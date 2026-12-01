<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fee adjustment types (old "List of fee adjustment"): a discount is a percent or a fixed amount (e.g. Early Bird
 * Php 250), on tuition, misc., tuition + misc. or tuition + misc. + other charges, and may hold for all semesters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('educational_assistances', function (Blueprint $table) {
            $table->decimal('percent', 7, 4)->nullable()->change();
            $table->decimal('fixed_amount', 12, 2)->nullable()->after('percent');
            $table->boolean('all_semesters')->default(false)->after('basis');
        });
    }

    public function down(): void
    {
        Schema::table('educational_assistances', function (Blueprint $table) {
            $table->dropColumn(['fixed_amount', 'all_semesters']);
        });
    }
};
