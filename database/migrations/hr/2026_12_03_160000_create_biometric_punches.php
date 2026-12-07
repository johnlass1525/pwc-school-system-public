<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biometric_punches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('biometric_enrollment_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->dateTime('punched_at');
            $table->string('direction', 3);
            $table->timestamps();

            $table->index(['biometric_enrollment_id', 'work_date', 'punched_at'], 'biometric_punches_by_day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biometric_punches');
    }
};
