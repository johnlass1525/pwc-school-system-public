<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Educational assistance (old system's Fee adjustments page): discounts and scholarships given as a percent of the
 * tuition fee, or of tuition + miscellaneous fees. A fee adjustment's amount is worked out from the percent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('educational_assistances', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sub_assistance')->nullable();
            $table->string('type', 20)->default('discount');
            $table->decimal('percent', 7, 4);
            $table->string('basis', 20)->default('tuition');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('fee_adjustments', function (Blueprint $table) {
            $table->foreignId('educational_assistance_id')->nullable()->after('enrollment_id')->constrained()->nullOnDelete();
            $table->string('basis', 20)->nullable()->after('percent');
        });
    }

    public function down(): void
    {
        Schema::table('fee_adjustments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('educational_assistance_id');
            $table->dropColumn('basis');
        });
        Schema::dropIfExists('educational_assistances');
    }
};
