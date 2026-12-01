<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Override student load: an approved maximum number of units for one enrollment (school year / term),
 * replacing the curriculum's block load as the limit on Add subjects. Each override is logged with its
 * approval number, approver and date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->decimal('max_units', 4, 1)->nullable()->after('load_type');
        });

        Schema::create('load_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->decimal('previous_max', 4, 1)->nullable();
            $table->decimal('new_max', 4, 1)->nullable(); // null = back to the curriculum maximum
            $table->string('approval_no', 50)->nullable();
            $table->string('approved_by');
            $table->date('approved_on');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('load_overrides');

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropColumn('max_units');
        });
    }
};
