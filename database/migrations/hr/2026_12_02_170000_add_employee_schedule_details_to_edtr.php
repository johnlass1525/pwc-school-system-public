<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('edtr_work_schedules', function (Blueprint $table) {
            $table->time('time_in')->nullable()->change();
            $table->time('time_out')->nullable()->change();
            $table->string('schedule_type', 16)->default('fixed');
            $table->time('break_starts_at')->nullable();
            $table->time('break_ends_at')->nullable();
            $table->unsignedSmallInteger('required_minutes')->nullable();
        });
    }

    public function down(): void
    {
        DB::table('edtr_work_schedules')->whereNull('time_in')->update(['time_in' => '08:00:00']);
        DB::table('edtr_work_schedules')->whereNull('time_out')->update(['time_out' => '18:00:00']);

        Schema::table('edtr_work_schedules', function (Blueprint $table) {
            $table->time('time_in')->nullable(false)->change();
            $table->time('time_out')->nullable(false)->change();
            $table->dropColumn(['schedule_type', 'break_starts_at', 'break_ends_at', 'required_minutes']);
        });
    }
};
