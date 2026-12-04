<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faculty > Substitution: another faculty member handles a class for a period (leave, absence), the class keeps its
 * own instructor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_substitutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('substitute_id')->constrained('employees');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['substitute_id', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_substitutions');
    }
};
