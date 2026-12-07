<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('salutation', 30)->nullable();
            $table->string('employment_category', 100)->nullable();
            $table->string('employment_type', 20)->nullable();
            $table->string('college', 150)->nullable();
            $table->string('team', 150)->nullable();
            $table->string('place_of_birth', 150)->nullable();
            $table->string('nationality', 100)->nullable();
            $table->string('religion', 100)->nullable();
            $table->text('peraa_no')->nullable();
            $table->string('father_name', 150)->nullable();
            $table->string('father_occupation', 150)->nullable();
            $table->boolean('father_is_living')->nullable();
            $table->string('mother_name', 150)->nullable();
            $table->string('mother_occupation', 150)->nullable();
            $table->boolean('mother_is_living')->nullable();
            $table->decimal('height_cm', 5, 2)->nullable();
            $table->decimal('weight_lbs', 5, 2)->nullable();
            $table->string('blood_type', 3)->nullable();
            $table->text('distinguishing_marks')->nullable();
            $table->text('remarks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn([
                'salutation', 'employment_category', 'employment_type', 'college', 'team',
                'place_of_birth', 'nationality', 'religion', 'peraa_no',
                'father_name', 'father_occupation', 'father_is_living',
                'mother_name', 'mother_occupation', 'mother_is_living',
                'height_cm', 'weight_lbs', 'blood_type', 'distinguishing_marks', 'remarks',
            ]);
        });
    }
};
