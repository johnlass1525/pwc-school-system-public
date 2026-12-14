<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admission > Student's Info Mgmt > Recruitment Info: how a student came to the school (who recruited them and how),
 * one record per student, listed on Admission > Search > Recruitment Listing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_recruitments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('source', 30);
            $table->string('recruited_by', 150)->nullable();
            $table->string('recruiter_type', 20)->nullable();
            $table->date('recruited_on')->nullable();
            $table->string('remarks', 255)->nullable();
            $table->foreignId('encoded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['source', 'recruited_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_recruitments');
    }
};
