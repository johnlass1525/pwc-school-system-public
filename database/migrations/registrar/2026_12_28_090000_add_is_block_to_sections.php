<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Block or non-block section (user decision 2026-12-03). A block section carries the full curriculum load of its year
 * level and semester for block-load students; a non-block section offers subjects to irregular students. Existing
 * sections are block sections.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->boolean('is_block')->default(true)->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->dropColumn('is_block');
        });
    }
};
