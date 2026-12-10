<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->longText('personnel_details')->nullable();
        });

        Schema::table('employee_education_records', function (Blueprint $table): void {
            $table->string('school_address')->nullable();
            $table->date('graduated_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employee_education_records', function (Blueprint $table): void {
            $table->dropColumn(['school_address', 'graduated_on']);
        });

        Schema::table('employees', function (Blueprint $table): void {
            $table->dropColumn('personnel_details');
        });
    }
};
