<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biometric_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->string('card_hash', 64)->nullable()->unique();
            $table->string('card_suffix', 4)->nullable();
            $table->longText('fingerprint')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biometric_enrollments');
    }
};
