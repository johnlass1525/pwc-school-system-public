<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who signs printed documents for each department: the department head (Principal for Basic Education,
 * Dean for College) and, when it differs from the school registrar, the registrar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('department_signatories', function (Blueprint $table) {
            $table->id();
            $table->string('department', 20)->unique();
            $table->string('head_title', 80);
            $table->string('head_name', 150)->nullable();
            $table->string('registrar_name', 150)->nullable();
            $table->timestamps();
        });

        $now = now();
        foreach (['preschool' => 'Principal', 'elementary' => 'Principal', 'junior_high' => 'Principal', 'senior_high' => 'Principal', 'college' => 'Dean'] as $department => $title) {
            DB::table('department_signatories')->insert(['department' => $department, 'head_title' => $title, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('department_signatories');
    }
};
