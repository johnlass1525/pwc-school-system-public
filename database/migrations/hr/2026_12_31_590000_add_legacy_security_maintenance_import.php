<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->string('legacy_guard_id', 20)->nullable()->unique();
        });

        Schema::create('legacy_security_maintenance_punches', function (Blueprint $table): void {
            $table->unsignedBigInteger('legacy_id')->primary();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->dateTime('punched_at');
            $table->string('direction', 3);
            $table->timestamps();
            $table->index(['employee_id', 'punched_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_security_maintenance_punches');
        Schema::table('employees', function (Blueprint $table): void {
            $table->dropUnique(['legacy_guard_id']);
            $table->dropColumn('legacy_guard_id');
        });
    }
};
