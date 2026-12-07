<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('edtr_settings', function (Blueprint $table) {
            $table->id();
            $table->string('section')->unique();
            $table->json('values');
            $table->timestamps();
        });

        Schema::create('edtr_work_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->time('time_in');
            $table->time('time_out');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['employee_id', 'starts_on']);
        });

        Schema::create('edtr_holiday_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('edtr_holidays', function (Blueprint $table) {
            $table->id();
            $table->date('holiday_date')->unique();
            $table->string('name');
            $table->foreignId('group_id')->nullable()->constrained('edtr_holiday_groups')->restrictOnDelete();
            $table->boolean('restrict_dtr')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->string('exception_status', 16)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->dropIndex(['exception_status']);
            $table->dropColumn('exception_status');
        });

        Schema::dropIfExists('edtr_holidays');
        Schema::dropIfExists('edtr_holiday_groups');
        Schema::dropIfExists('edtr_work_schedules');
        Schema::dropIfExists('edtr_settings');
    }
};
