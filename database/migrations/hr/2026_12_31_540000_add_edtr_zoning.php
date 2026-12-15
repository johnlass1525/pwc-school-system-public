<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('edtr_zones', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('location', 150)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('employees', function (Blueprint $table): void {
            $table->foreignId('edtr_zone_id')->nullable()->constrained('edtr_zones')->restrictOnDelete();
        });

        Schema::table('biometric_punches', function (Blueprint $table): void {
            $table->foreignId('edtr_zone_id')->nullable()->constrained('edtr_zones')->restrictOnDelete();
            $table->boolean('zone_assignment_matched')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('biometric_punches', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('edtr_zone_id');
            $table->dropColumn('zone_assignment_matched');
        });

        Schema::table('employees', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('edtr_zone_id');
        });

        Schema::dropIfExists('edtr_zones');
    }
};
