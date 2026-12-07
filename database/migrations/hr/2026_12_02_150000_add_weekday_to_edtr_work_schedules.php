<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('edtr_work_schedules', function (Blueprint $table) {
            $table->unsignedTinyInteger('weekday')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('edtr_work_schedules', function (Blueprint $table) {
            $table->dropColumn('weekday');
        });
    }
};
