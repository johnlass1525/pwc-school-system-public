<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_dropdown_options', function (Blueprint $table) {
            $table->id();
            $table->string('field', 30);
            $table->string('name', 150);
            $table->string('value', 20)->nullable();
            $table->timestamps();
            $table->unique(['field', 'name']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->json('dropdown_labels')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('dropdown_labels');
        });

        Schema::dropIfExists('employee_dropdown_options');
    }
};
